<?php

declare(strict_types=1);

namespace Shrinkee\Internal;

use Shrinkee\Limits;
use Shrinkee\ManyResult;
use Shrinkee\ShrinkeeApiException;

/**
 * One run of `processMany`: several transfers at a time on one curl multi handle.
 *
 * @internal
 */
final class ManyRunner
{
    private const WAIT_SECONDS = 0.05;

    /** @var \Iterator<mixed> */
    private \Iterator $inputs;
    private \CurlMultiHandle $multi;
    private int $position = 0;
    /** @var array<int, ManyJob> Jobs whose transfer is running, by handle id */
    private array $active = [];
    /** @var list<ManyJob> Jobs that wait for the time of their next attempt */
    private array $waiting = [];
    /** @var list<ManyResult> Results that are not yet handed to the caller */
    private array $ready = [];
    private ?ShrinkeeApiException $fatal = null;

    public function __construct(
        private readonly Transport $transport,
        private readonly Job $job,
        private readonly int $retries,
        private readonly int $concurrency,
    ) {
    }

    /**
     * @param iterable<mixed> $inputs
     * @return \Generator<int, ManyResult>
     */
    public function run(iterable $inputs): \Generator
    {
        $this->inputs = (static fn (): \Generator => yield from $inputs)();
        $this->multi = curl_multi_init();
        try {
            do {
                $this->fill();
                $this->startWaiting();
                if ($this->ready === []) {
                    $this->transfer();
                }
                while ($this->ready !== []) {
                    yield array_shift($this->ready);
                }
            } while ($this->active !== [] || $this->waiting !== [] || $this->hasMore());
            while ($this->fatal !== null && $this->inputs->valid()) {
                [$id] = $this->take();
                yield new ManyResult($id, error: self::abortedAfter($this->fatal));
            }
        } finally {
            foreach ($this->active as $job) {
                $this->remove($job);
            }
            curl_multi_close($this->multi);
        }
    }

    private function hasMore(): bool
    {
        return $this->fatal === null && $this->inputs->valid();
    }

    /** Takes inputs while there are free slots. One that fails at once takes none: its result goes out first. */
    private function fill(): void
    {
        while (
            $this->ready === []
            && count($this->active) + count($this->waiting) < $this->concurrency
            && $this->hasMore()
        ) {
            [$id, $file] = $this->take();
            try {
                $upload = Upload::read($file, Limits::MAX_FILE_BYTES);
                $this->start(new ManyJob($id, $upload, Transport::idempotencyKey(null)));
            } catch (ShrinkeeApiException $error) {
                $this->ready[] = new ManyResult($id, error: $error);
            }
        }
    }

    /** @return array{string, mixed} The ID and the file of the next input */
    private function take(): array
    {
        $item = $this->inputs->current();
        $this->inputs->next();
        $position = $this->position++;
        if (is_array($item) && isset($item['id'], $item['file']) && is_string($item['id'])) {
            return [$item['id'], $item['file']];
        }

        return is_string($item) ? [$item, $item] : [(string) $position, $item];
    }

    private function start(ManyJob $job): void
    {
        $job->request = $this->transport->post($this->job, $job->upload, $job->key);
        $this->active[spl_object_id($job->request->handle)] = $job;
        curl_multi_add_handle($this->multi, $job->request->handle);
    }

    private function remove(ManyJob $job): void
    {
        if ($job->request !== null) {
            curl_multi_remove_handle($this->multi, $job->request->handle);
            unset($this->active[spl_object_id($job->request->handle)]);
            $job->request = null;
        }
    }

    private function startWaiting(): void
    {
        $now = microtime(true);
        $due = array_filter($this->waiting, static fn (ManyJob $job): bool => $job->readyAt <= $now);
        $this->waiting = array_values(array_diff_key($this->waiting, $due));
        foreach ($due as $job) {
            $this->start($job);
        }
    }

    /** Moves the running transfers on and collects those that finished. */
    private function transfer(): void
    {
        $running = 0;
        do {
            $code = curl_multi_exec($this->multi, $running);
        } while ($code === CURLM_CALL_MULTI_PERFORM);
        while (($info = curl_multi_info_read($this->multi)) !== false) {
            $handle = $info['handle'];
            assert($handle instanceof \CurlHandle);
            $job = $this->active[spl_object_id($handle)] ?? null;
            if ($job?->request === null) {
                continue;
            }
            $result = $info['result'];
            assert(is_int($result));
            $answer = $job->request->answer((string) curl_multi_getcontent($handle), $result);
            $this->remove($job);
            $this->finish($job, $answer);
        }
        if ($this->ready !== []) {
            return;
        }
        if ($running > 0) {
            curl_multi_select($this->multi, self::WAIT_SECONDS);
        } elseif ($this->waiting !== []) {
            $soonest = min(array_map(static fn (ManyJob $job): float => $job->readyAt, $this->waiting));
            Retry::sleep(min(self::WAIT_SECONDS, $soonest - microtime(true)));
        }
    }

    private function finish(ManyJob $job, Answer $answer): void
    {
        try {
            $this->ready[] = new ManyResult($job->id, result: $answer->image());
        } catch (ShrinkeeApiException $error) {
            if ($job->attempt < $this->retries && Retry::isTransient($error)) {
                $job->readyAt = microtime(true) + Retry::delay($error, $job->attempt);
                $job->attempt++;
                $this->waiting[] = $job;

                return;
            }
            $this->ready[] = new ManyResult($job->id, error: $error);
            if (self::isFatal($error)) {
                $this->fatal ??= $error;
            }
        }
    }

    /** True when every other file of the run would fail in the same way. */
    private static function isFatal(ShrinkeeApiException $error): bool
    {
        return in_array($error->status, [401, 402, 403], true) || $error->errorCode === 'DAILY_CAP_REACHED';
    }

    private static function abortedAfter(ShrinkeeApiException $fatal): ShrinkeeApiException
    {
        return new ShrinkeeApiException(
            'Stopped after a fatal error',
            'ABORTED_AFTER_FATAL',
            $fatal->status,
            [
                'code' => $fatal->errorCode,
                'message' => $fatal->getMessage(),
                'status' => $fatal->status,
                'details' => $fatal->details,
                'requestId' => $fatal->requestId,
            ],
        );
    }
}
