# Changelog

## 1.0.0 — 2026-12-29, first public release

- One image per request: `process`, `optimize`, `resize` and `whoami`
- `processMany` with a concurrency limit from 1 to 16, a lazily read input list, and a stop on fatal errors
- WebP, AVIF, JPEG, PNG and JPEG XL
- Retries on HTTP 429, HTTP 503 and network errors, with the same `Idempotency-Key`; `Retry-After` in seconds or as an HTTP date
- The key never appears in an error, a log line or a text form of the client
