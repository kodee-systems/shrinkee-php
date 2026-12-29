<?php

declare(strict_types=1);

namespace Shrinkee\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shrinkee\Bytes;
use Shrinkee\ImageResult;
use Shrinkee\Internal\Retry;
use Shrinkee\ManyResult;
use Shrinkee\ShrinkeeApiException;
use Shrinkee\ShrinkeeClient;

final class ShrinkeeClientTest extends TestCase
{
    private static StubServer $stub;
    private const FIXTURE = __DIR__ . '/../fixtures/sample-400x300.png';
    private const KEY = 'shk_test_conformance_key';

    public static function setUpBeforeClass(): void
    {
        self::$stub = new StubServer();
        self::$stub->start();
    }

    public static function tearDownAfterClass(): void
    {
        self::$stub->stop();
    }

    protected function setUp(): void
    {
        self::$stub->scenario('ok');
    }

    private function client(?int $maxRetries = null, string $suffix = ''): ShrinkeeClient
    {
        return new ShrinkeeClient(self::KEY, self::$stub->url . $suffix, $maxRetries);
    }

    public function testProcessSendsTheRightRequest(): void
    {
        $result = $this->client()->process(self::FIXTURE, format: 'webp', quality: 80);
        $request = self::$stub->requests()[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('/v1/process', $request['path']);
        self::assertSame('Bearer ' . self::KEY, $request['headers']['authorization']);
        self::assertSame(['format' => 'webp', 'quality' => '80'], $request['fields']);
        self::assertSame('file', $request['file']['field']);
        self::assertSame('sample-400x300.png', $request['file']['filename']);
        self::assertSame('image/webp', $result->contentType);
        self::assertSame('req_ok', $result->requestId);
        self::assertFalse($result->originalKept);
        self::assertSame('RIFF....WEBPstub-image-bytes', $result->data);
    }

    public function testOmittedOptionsAreNotSent(): void
    {
        $this->client()->optimize(self::FIXTURE);
        $request = self::$stub->requests()[0];
        self::assertSame('/v1/optimize', $request['path']);
        self::assertSame([], $request['fields']);
    }

    public function testResizeSendsItsFieldsAndNothingElse(): void
    {
        $this->client()->resize(self::FIXTURE, width: 400, resizeMode: 'fit');
        $request = self::$stub->requests()[0];
        self::assertSame('/v1/resize', $request['path']);
        self::assertSame(['width' => '400', 'resize_mode' => 'fit'], $request['fields']);
    }

    public function testWhoami(): void
    {
        $who = $this->client()->whoami();
        self::assertSame('w1', $who->workspaceId);
        self::assertSame('Team', $who->workspaceName);
        self::assertSame('GET', self::$stub->requests()[0]['method']);
    }

    /** @return array<string, array{string}> */
    public static function formats(): array
    {
        return ['webp' => ['webp'], 'avif' => ['avif'], 'jpeg' => ['jpeg'], 'png' => ['png'], 'jxl' => ['jxl']];
    }

    #[DataProvider('formats')]
    public function testEveryOutputFormatIsSent(string $format): void
    {
        $this->client()->process(self::FIXTURE, format: $format);
        self::assertSame($format, self::$stub->requests()[0]['fields']['format']);
    }

    public function testQualityBounds(): void
    {
        $this->client()->process(self::FIXTURE, quality: 1);
        $this->client()->process(self::FIXTURE, quality: 100);
        self::assertCount(2, self::$stub->requests());
        foreach ([0, 101] as $bad) {
            try {
                $this->client()->process(self::FIXTURE, quality: $bad);
                self::fail('quality ' . $bad . ' was accepted');
            } catch (ShrinkeeApiException $error) {
                self::assertSame('INVALID_REQUEST', $error->errorCode);
            }
        }
        self::assertCount(2, self::$stub->requests());
    }

    public function testResizeNeedsASizeAndAValidMode(): void
    {
        $this->expectException(ShrinkeeApiException::class);
        try {
            $this->client()->resize(self::FIXTURE);
        } finally {
            self::assertSame([], self::$stub->requests());
        }
    }

    public function testAResultIsPrintedWithoutThePicture(): void
    {
        $picture = str_repeat('x', 1_000_000);
        $result = new ImageResult($picture, 'image/webp');
        foreach ([$result, new ManyResult('a.jpg', $result), new Bytes($picture)] as $value) {
            ob_start();
            var_dump($value);
            self::assertLessThan(600, strlen((string) ob_get_clean()));
            self::assertLessThan(600, strlen(print_r($value, true)));
        }
    }

    public function testBytesStreamAndPathAreDifferentKinds(): void
    {
        $bytes = (string) file_get_contents(self::FIXTURE);
        $this->client()->process(new Bytes($bytes, 'from bytes.png'));
        $stream = fopen(self::FIXTURE, 'rb');
        $this->client()->process($stream);
        // A string that is not a file is a missing path, never image bytes.
        try {
            $this->client()->process($bytes);
            self::fail('bytes were accepted as a path');
        } catch (ShrinkeeApiException $error) {
            self::assertSame('INVALID_REQUEST', $error->errorCode);
        }
        $requests = self::$stub->requests();
        self::assertCount(2, $requests);
        self::assertSame(strlen($bytes), $requests[0]['file']['bytes']);
        self::assertSame(sha1($bytes), $requests[0]['file']['sha1']);
        self::assertSame(sha1($bytes), $requests[1]['file']['sha1']);
    }

    /** @return array<string, array{string}> */
    public static function oddNames(): array
    {
        return [
            'spaces' => ['my holiday photo.png'],
            'diacritics' => ['Športový deň ľščťžýáíé.png'],
            'quotes' => ['say "hi" and it\'s fine.png'],
            'dots' => ['archive.2024.06.final.v2.png'],
        ];
    }

    #[DataProvider('oddNames')]
    public function testOddFileNamesArriveWhole(string $name): void
    {
        $this->client()->process(new Bytes((string) file_get_contents(self::FIXTURE), $name));
        $sent = self::$stub->requests()[0]['file']['filename'];
        // A quote may be escaped by the form encoder; the name must otherwise be intact.
        self::assertSame($name, str_replace(['%22', '\\"'], '"', $sent));
    }

    public function testOriginalKeptIsReported(): void
    {
        self::$stub->scenario('original-kept');
        $result = $this->client()->optimize(self::FIXTURE);
        self::assertTrue($result->originalKept);
        self::assertSame('image/png', $result->contentType);
    }

    /** @return array<string, array{int}> */
    public static function errorStatuses(): array
    {
        $out = [];
        foreach ([401, 402, 403, 409, 413, 415, 422, 500] as $status) {
            $out[(string) $status] = [$status];
        }

        return $out;
    }

    #[DataProvider('errorStatuses')]
    public function testErrorEnvelope(int $status): void
    {
        self::$stub->scenario('error:' . $status);
        try {
            $this->client(0)->process(self::FIXTURE);
            self::fail('no error');
        } catch (ShrinkeeApiException $error) {
            self::assertSame($status, $error->status);
            self::assertSame('E_' . $status, $error->errorCode);
            self::assertSame('stub E_' . $status, $error->getMessage());
            self::assertSame('req_err', $error->requestId);
            self::assertSame('https://shrinkee.com/docs/errors#E_' . $status, $error->docsUrl());
        }
    }

    public function testHtmlEmptyAndBrokenJsonBodies(): void
    {
        foreach (['html' => 502, 'empty' => 500, 'brokenjson' => 500] as $scenario => $status) {
            self::$stub->scenario($scenario);
            try {
                $this->client(0)->process(self::FIXTURE);
                self::fail('no error');
            } catch (ShrinkeeApiException $error) {
                self::assertSame($status, $error->status);
                self::assertSame('HTTP_ERROR', $error->errorCode);
            }
        }
    }

    public function testRetriesKeepTheSameKeyAndGiveUpAfterTwo(): void
    {
        self::$stub->scenario('flaky:2:429');
        $this->client()->process(self::FIXTURE);
        $keys = array_map(static fn(array $r): string => $r['headers']['idempotency-key'], self::$stub->requests());
        self::assertCount(3, $keys);
        self::assertCount(1, array_unique($keys));

        self::$stub->scenario('flaky:9:503');
        try {
            $this->client()->process(self::FIXTURE);
            self::fail('no error');
        } catch (ShrinkeeApiException $error) {
            self::assertSame(503, $error->status);
        }
        self::assertCount(3, self::$stub->requests());
    }

    public function testOtherClientErrorsAndWhoamiAreNotRetried(): void
    {
        self::$stub->scenario('error:422:retry');
        try {
            $this->client()->process(self::FIXTURE);
        } catch (ShrinkeeApiException) {
        }
        self::assertCount(1, self::$stub->requests());
        self::$stub->scenario('error:503:retry');
        try {
            $this->client()->whoami();
        } catch (ShrinkeeApiException) {
        }
        self::assertCount(1, self::$stub->requests());
    }

    public function testADailyCapAnswerIsNotRetried(): void
    {
        self::$stub->scenario('errorcode:429:DAILY_CAP_REACHED');
        try {
            $this->client()->process(self::FIXTURE);
            self::fail('no error');
        } catch (ShrinkeeApiException $error) {
            self::assertSame('DAILY_CAP_REACHED', $error->errorCode);
        }
        self::assertCount(1, self::$stub->requests());

        self::$stub->scenario('errorcode:429:DAILY_CAP_REACHED');
        $run = $this->client()->processMany(array_fill(0, 3, self::FIXTURE), concurrency: 1);
        $results = iterator_to_array($run, false);
        self::assertCount(3, $results);
        self::assertCount(1, self::$stub->requests());
    }

    public function testEntriesThatFailAtOnceAreHandedOverOneByOne(): void
    {
        $big = sys_get_temp_dir() . '/shrinkee-test-big-' . getmypid() . '.bin';
        $handle = fopen($big, 'wb');
        ftruncate($handle, 50 * 1024 * 1024 + 1);
        fclose($handle);
        $pulled = 0;
        $entries = (static function () use ($big, &$pulled) {
            for ($i = 0; $i < 100000; $i++) {
                $pulled++;
                yield $big;
            }
        })();
        $seen = 0;
        foreach ($this->client()->processMany($entries) as $item) {
            self::assertSame('HTTP_LIMIT_EXCEEDED', $item->error->errorCode);
            if (++$seen >= 5) {
                break;
            }
        }
        @unlink($big);
        self::assertLessThan(20, $pulled);
        self::assertCount(0, self::$stub->requests());
    }

    public function testRetryAfterAsAnHttpDate(): void
    {
        self::assertSame(12.0, Retry::seconds('12'));
        foreach (['12.5', '-1', 'inf', 'soon', 'tomorrow'] as $junk) {
            self::assertNull(Retry::seconds($junk), $junk);
        }
        $future = Retry::seconds(gmdate('D, d M Y H:i:s', time() + 30) . ' GMT');
        self::assertNotNull($future);
        self::assertEqualsWithDelta(30, $future, 2);
        self::assertSame(0.0, Retry::seconds(gmdate('D, d M Y H:i:s', time() - 30) . ' GMT'));
        // A date in the past means "now": the retry follows at once.
        self::$stub->scenario('flaky-date:1:429');
        $started = microtime(true);
        $this->client()->process(self::FIXTURE);
        self::assertLessThan(2.0, microtime(true) - $started);
        self::assertCount(2, self::$stub->requests());
        // The error carries the value in seconds.
        self::$stub->scenario('error:429:date');
        try {
            $this->client(0)->process(self::FIXTURE);
        } catch (ShrinkeeApiException $error) {
            self::assertEqualsWithDelta(30, (float) $error->retryAfter, 2);
        }
    }

    public function testIdempotencyKeys(): void
    {
        $this->client()->process(self::FIXTURE);
        $this->client()->process(self::FIXTURE);
        $this->client()->process(self::FIXTURE, idempotencyKey: 'my-own-key-0001');
        $keys = array_map(static fn(array $r): string => $r['headers']['idempotency-key'], self::$stub->requests());
        self::assertGreaterThanOrEqual(8, strlen($keys[0]));
        self::assertLessThanOrEqual(128, strlen($keys[0]));
        self::assertNotSame($keys[0], $keys[1]);
        self::assertSame('my-own-key-0001', $keys[2]);
        foreach (['short', str_repeat('k', 129)] as $bad) {
            try {
                $this->client()->process(self::FIXTURE, idempotencyKey: $bad);
                self::fail('key accepted');
            } catch (ShrinkeeApiException $error) {
                self::assertSame('INVALID_IDEMPOTENCY_KEY', $error->errorCode);
            }
        }
    }

    public function testEmptyKeyIsRefusedBeforeARequest(): void
    {
        $client = new ShrinkeeClient('   ', self::$stub->url);
        try {
            $client->process(self::FIXTURE);
            self::fail('no error');
        } catch (ShrinkeeApiException $error) {
            self::assertSame('MISSING_API_KEY', $error->errorCode);
        }
        self::assertSame([], self::$stub->requests());
    }

    public function testBaseUrlWithATrailingSlash(): void
    {
        $this->client(null, '/')->process(self::FIXTURE);
        self::assertSame('/v1/process', self::$stub->requests()[0]['path']);
    }

    public function testTheKeyNeverAppearsInDumpsOrErrors(): void
    {
        $client = $this->client();
        self::assertStringNotContainsString(self::KEY, print_r($client, true));
        ob_start();
        var_dump($client);
        self::assertStringNotContainsString(self::KEY, (string) ob_get_clean());
        $this->expectException(\LogicException::class);
        serialize($client);
    }

    public function testErrorsDoNotContainTheKey(): void
    {
        self::$stub->scenario('error:401');
        try {
            $this->client(0)->process(self::FIXTURE);
        } catch (ShrinkeeApiException $error) {
            self::assertStringNotContainsString(self::KEY, (string) $error);
        }
    }

    public function testATimeoutIsANetworkError(): void
    {
        self::$stub->scenario('slow:1500');
        $client = new ShrinkeeClient(self::KEY, self::$stub->url, 0, 0.3);
        try {
            $client->process(self::FIXTURE);
            self::fail('no error');
        } catch (ShrinkeeApiException $error) {
            self::assertSame('NETWORK_ERROR', $error->errorCode);
            self::assertSame(0, $error->status);
        }
    }

    public function testAnUnreachableServerIsANetworkErrorAfterRetries(): void
    {
        $client = new ShrinkeeClient(self::KEY, 'http://127.0.0.1:1', 1);
        try {
            $client->process(self::FIXTURE);
            self::fail('no error');
        } catch (ShrinkeeApiException $error) {
            self::assertSame('NETWORK_ERROR', $error->errorCode);
        }
    }

    public function testAnEmptyInputIsRefusedBeforeARequest(): void
    {
        $empty = (string) tempnam(sys_get_temp_dir(), 'empty');
        try {
            foreach ([new Bytes(''), $empty, fopen('php://memory', 'rb')] as $file) {
                try {
                    $this->client()->process($file);
                    self::fail('an empty file was sent');
                } catch (ShrinkeeApiException $error) {
                    self::assertSame('INVALID_REQUEST', $error->errorCode);
                }
            }
            foreach ($this->client()->processMany([new Bytes(''), $empty]) as $item) {
                self::assertSame('INVALID_REQUEST', $item->error?->errorCode);
            }
        } finally {
            unlink($empty);
        }
        self::assertSame([], self::$stub->requests());
    }

    public function testAFileNameCannotBreakOutOfItsHeader(): void
    {
        $this->client()->process(new Bytes('image', "a\r\nX-Injected: 1.png"));
        $sent = self::$stub->requests()[0];
        self::assertArrayNotHasKey('x-injected', $sent['headers']);
        self::assertStringContainsString('%0D%0A', $sent['file']['filename']);
    }

    public function testTheKeyIsNotExported(): void
    {
        self::assertStringNotContainsString(self::KEY, var_export($this->client(), true));
        self::assertStringNotContainsString(self::KEY, print_r((array) $this->client(), true));
    }

    public function testProcessManyRefusesOptionsOfTheOtherOperationBeforeItReadsAFile(): void
    {
        $inputs = (static function (): \Generator {
            self::fail('the input was read');
            yield;
        })();
        $wrong = [['quality' => 500], ['width' => 10], ['operation' => 'resize', 'width' => 10, 'maxWidth' => 10]];
        foreach ($wrong as $options) {
            try {
                $this->client()->processMany($inputs, ...$options);
                self::fail('accepted');
            } catch (ShrinkeeApiException $error) {
                self::assertSame('INVALID_REQUEST', $error->errorCode);
            }
        }
    }

    // ---- processMany ------------------------------------------------------------------------------

    public function testProcessManyReturnsOneResultPerFile(): void
    {
        $paths = array_fill(0, 7, self::FIXTURE);
        $results = iterator_to_array($this->client()->processMany($paths, format: 'webp', quality: 70), false);
        self::assertCount(7, $results);
        foreach ($results as $item) {
            self::assertTrue($item->ok());
        }
        $requests = self::$stub->requests();
        self::assertCount(7, $requests);
        $keys = array_map(static fn(array $r): string => $r['headers']['idempotency-key'], $requests);
        self::assertCount(7, array_unique($keys), 'every image has its own key');
        self::assertSame('/v1/optimize', $requests[0]['path']);
        self::assertSame(['format' => 'webp', 'quality' => '70'], $requests[0]['fields']);
    }

    public function testProcessManyRunsInParallel(): void
    {
        self::$stub->scenario('slow:300');
        $started = microtime(true);
        $run = $this->client()->processMany(array_fill(0, 8, self::FIXTURE), concurrency: 4);
        $results = iterator_to_array($run, false);
        $elapsed = microtime(true) - $started;
        self::assertCount(8, $results);
        self::assertLessThan(1.8, $elapsed, 'eight 0.3 s calls at four at a time take about 0.6 s, not 2.4 s');
    }

    public function testProcessManyKeepsAtMostNInFlight(): void
    {
        self::$stub->scenario('slow:200');
        iterator_to_array($this->client()->processMany(array_fill(0, 6, self::FIXTURE), concurrency: 2), false);
        $times = array_map(static fn(array $r): float => $r['at'], self::$stub->requests());
        sort($times);
        // With two at a time and 0.2 s per call, the third call starts at least 0.15 s after the first.
        self::assertGreaterThan(0.15, $times[2] - $times[0]);
    }

    public function testProcessManyReadsTheListLazily(): void
    {
        $pulled = 0;
        $generator = (static function () use (&$pulled): \Generator {
            for ($i = 0; $i < 100_000; $i++) {
                $pulled++;
                yield self::FIXTURE;
            }
        })();
        $before = memory_get_usage();
        $seen = 0;
        foreach ($this->client()->processMany($generator, concurrency: 4) as $item) {
            $seen++;
            self::assertTrue($item->ok());
            if ($seen === 20) {
                break;
            }
        }
        self::assertLessThan(40, $pulled, 'only the inputs that were needed were pulled');
        self::assertLessThan(8 * 1024 * 1024, memory_get_usage() - $before);
        // Transfers that were dropped may still reach the stub, and the next test must not count them.
        usleep(300_000);
    }

    public function testOneFailureDoesNotStopTheRun(): void
    {
        $items = [self::FIXTURE, '/no/such/file.png', self::FIXTURE];
        $results = iterator_to_array($this->client()->processMany($items), false);
        self::assertCount(3, $results);
        $failed = array_values(array_filter($results, static fn($r): bool => !$r->ok()));
        self::assertCount(1, $failed);
        self::assertSame('/no/such/file.png', $failed[0]->id);
        self::assertCount(2, self::$stub->requests());
    }

    public function testAFatalErrorStopsSchedulingAndMarksTheRest(): void
    {
        self::$stub->scenario('error:402');
        $run = $this->client()->processMany(array_fill(0, 12, self::FIXTURE), concurrency: 1);
        $results = iterator_to_array($run, false);
        self::assertCount(12, $results);
        self::assertSame(402, $results[0]->error?->status);
        $aborted = array_filter($results, static fn($r): bool => $r->error?->errorCode === 'ABORTED_AFTER_FATAL');
        self::assertCount(11, $aborted);
        self::assertCount(1, self::$stub->requests());
        $first = array_values($aborted)[0];
        self::assertSame('E_402', $first->error?->details['code']);
    }

    public function testAFileOver50MiBIsRefusedWithoutARequest(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'big');
        $handle = fopen((string) $path, 'wb');
        ftruncate($handle, 50 * 1024 * 1024 + 1);
        fclose($handle);
        try {
            $results = iterator_to_array($this->client()->processMany([$path]), false);
        } finally {
            unlink((string) $path);
        }
        self::assertSame('HTTP_LIMIT_EXCEEDED', $results[0]->error?->errorCode);
        self::assertSame(413, $results[0]->error?->status);
        self::assertSame([], self::$stub->requests());
    }

    public function testProcessManyResizeAndIds(): void
    {
        $second = new Bytes((string) file_get_contents(self::FIXTURE), 'two.png');
        $inputs = [['id' => 'one', 'file' => self::FIXTURE], $second];
        $run = $this->client()->processMany($inputs, operation: 'resize', width: 100);
        $results = iterator_to_array($run, false);
        $ids = array_map(static fn($r): string => $r->id, $results);
        sort($ids);
        self::assertSame(['1', 'one'], $ids);
        self::assertSame('/v1/resize', self::$stub->requests()[0]['path']);
        self::assertSame(['width' => '100'], self::$stub->requests()[0]['fields']);
    }

    public function testProcessManyRetriesFiveTimesAndKeepsTheKey(): void
    {
        self::$stub->scenario('flaky:5:503');
        $results = iterator_to_array($this->client()->processMany([self::FIXTURE]), false);
        self::assertTrue($results[0]->ok());
        $keys = array_map(static fn(array $r): string => $r['headers']['idempotency-key'], self::$stub->requests());
        self::assertCount(6, $keys);
        self::assertCount(1, array_unique($keys));
    }

    public function testProcessManyChecksItsArguments(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        iterator_to_array($this->client()->processMany([], concurrency: 17));
    }

    public function testOneClientCanRunSeveralManyRunsAtOnce(): void
    {
        $client = $this->client();
        $a = $client->processMany(array_fill(0, 3, self::FIXTURE));
        $b = $client->processMany(array_fill(0, 3, self::FIXTURE));
        $count = 0;
        while ($a->valid() || $b->valid()) {
            foreach ([$a, $b] as $run) {
                if ($run->valid()) {
                    self::assertTrue($run->current()->ok());
                    $run->next();
                    $count++;
                }
            }
        }
        self::assertSame(6, $count);
    }
}
