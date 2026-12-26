<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3FilestorageWeb\Http;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Rasuvaeff\Yii3Filestorage\File;
use Rasuvaeff\Yii3Filestorage\Policy\DeliveryOptions;
use Rasuvaeff\Yii3Filestorage\Store\RangeReadableStoreInterface;
use Rasuvaeff\Yii3Filestorage\Store\StoreInterface;
use Rasuvaeff\Yii3Filestorage\Stream\LimitedStream;
use Yiisoft\Http\ContentDispositionHeader;
use Yiisoft\Http\Header;
use Yiisoft\Http\Status;

/**
 * Turns a stored file into a download response, with ranges where they work.
 *
 * The interesting decision is when to advertise `Accept-Ranges`, and it is a
 * question about the *store*, not about the body in hand. Three cases:
 *
 * - The store implements {@see RangeReadableStoreInterface}: it has a real
 *   range primitive, so a range costs one ranged read.
 * - It does not, but the body is seekable and knows its length — a local file:
 *   windowing it with {@see LimitedStream} is a seek, which is just as cheap.
 * - Neither, which is every object store: `readStream()` gives a forward-only
 *   body and honouring a range would mean downloading and discarding the
 *   prefix. So no `Accept-Ranges`, and a full `200`. That is the honest answer,
 *   and for S3 the right fix is a presigned URL, which S3 ranges natively.
 *
 * The first case is why this is written rather than delegated: a response
 * builder handed only a stream can serve the second case and never the first.
 *
 * @api
 */
final readonly class FileResponseFactory
{
    public function __construct(
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
    ) {}

    /**
     * The type and the disposition are both the options': core decides them
     * together, active content included, and there is no second say here.
     *
     * @param StoreInterface|null $store The store the body came from, for the
     *        range-capability question. Null when there is no store to ask —
     *        a derivative rendition: the body alone decides, so a seekable
     *        rendition stream is windowed and a forward-only one is served as
     *        a full `200`.
     * @param string|null $rangeHeader The request's `Range`, when it had one
     *        and any `If-Range` precondition passed.
     */
    public function create(
        File $file,
        ?StoreInterface $store,
        StreamInterface $stream,
        DeliveryOptions $options,
        ?string $rangeHeader = null,
    ): ResponseInterface {
        $rangeable = $store instanceof RangeReadableStoreInterface
            || ($stream->isSeekable() && $stream->getSize() !== null);

        $response = $this->responses->createResponse()
            ->withHeader(Header::CONTENT_TYPE, $options->responseMediaType)
            ->withHeader(
                ContentDispositionHeader::name(),
                ContentDispositionHeader::value(
                    $options->forceDownload ? ContentDispositionHeader::ATTACHMENT : ContentDispositionHeader::INLINE,
                    $options->downloadName,
                ),
            );

        if (!$rangeable) {
            return $response->withBody($stream);
        }

        // The body in hand wins over the row: a stream that knows its own
        // length is the honest answer, and the persisted size only stands in
        // when it does not. A range is then computed against the same number
        // `Content-Length` reports.
        $size = max(0, $stream->getSize() ?? $file->size);

        $range = $rangeHeader === null || $rangeHeader === ''
            ? false
            : ByteRange::parse($rangeHeader, $size);

        if ($range === null) {
            $stream->close();

            // Without the file's own type and disposition. A browser handed
            // `attachment; filename="report.pdf"` with `application/pdf` and
            // an empty body saves a zero-byte report.pdf that looks like a
            // download that worked.
            return $response
                ->withStatus(Status::RANGE_UNSATISFIABLE)
                ->withoutHeader(Header::CONTENT_TYPE)
                ->withoutHeader(Header::CONTENT_DISPOSITION)
                ->withHeader(Header::ACCEPT_RANGES, 'bytes')
                ->withHeader(Header::CONTENT_RANGE, "bytes */{$size}")
                ->withHeader(Header::CONTENT_LENGTH, '0')
                ->withBody($this->streams->createStream());
        }

        if ($range === false) {
            return $response
                ->withHeader(Header::ACCEPT_RANGES, 'bytes')
                ->withHeader(Header::CONTENT_LENGTH, (string) $size)
                ->withBody($stream);
        }

        if ($store instanceof RangeReadableStoreInterface) {
            $ranged = $store->streamRange($file, $range->first, $range->length());
            if ($ranged instanceof StreamInterface) {
                $stream->close();

                return $response
                    ->withStatus(Status::PARTIAL_CONTENT)
                    ->withHeader(Header::ACCEPT_RANGES, 'bytes')
                    ->withHeader(Header::CONTENT_RANGE, $range->contentRange($size))
                    ->withHeader(Header::CONTENT_LENGTH, (string) $range->length())
                    ->withBody($ranged);
            }

            // The object disappeared between stream() and streamRange(). A
            // forward-only source cannot safely fulfil the requested window,
            // so fall back to an ordinary representation instead of labeling
            // its first bytes as a later range.
            if (!$stream->isSeekable()) {
                return $response
                    ->withHeader(Header::CONTENT_LENGTH, (string) $size)
                    ->withBody($stream);
            }
        }

        return $response
            ->withStatus(Status::PARTIAL_CONTENT)
            ->withHeader(Header::ACCEPT_RANGES, 'bytes')
            ->withHeader(Header::CONTENT_RANGE, $range->contentRange($size))
            ->withHeader(Header::CONTENT_LENGTH, (string) $range->length())
            ->withBody(new LimitedStream($stream, $range->first, $range->length()));
    }
}
