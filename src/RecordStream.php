<?php
namespace Thinkawitch\FdtBin;

use RuntimeException;
use ValueError;

/**
 * Streams records from a .bin file one at a time, keeping only a single record in memory.
 *
 * The file is read into fixed-size chunks and decoded in place, so memory usage stays
 * bounded no matter how large the file is. Use seek() to jump directly to an offset —
 * e.g. from Pnt::offs or NumIndex::find() — for random access into big files.
 */
final class RecordStream implements \SeekableIterator
{
    /** Size of each read chunk; records larger than this are still decoded, they just span more chunks. */
    private const int CHUNK_SIZE = 1 << 20; // 1 MiB

    /** @var resource|null File handle (null once closed). */
    private $file;

    private string $buffer = '';
    private int $bufferStart = 0; // file offset of buffer[0]
    private int $pos = 0;         // next unread byte in the buffer
    private bool $eof = false;    // no more data available from the file

    private ?Decoded $current = null;
    private int $index = 0;     // record ordinal within the current pass (reset by rewind()/seek())
    private int $consumed = 0;  // bytes consumed from the file so far
    private ?int $recordStart = null;

    public function __construct(
        private FdtBinReader $reader,
        /** @var resource */ $file,
        private Fdt $fdt,
        private bool $flat,
    ) {
        $this->file = $file;
        // Start ready-to-use: the first record is already loaded, so both foreach
        // (which rewinds) and manual current()/next() loops work out of the box.
        $this->current = $this->readNext();
    }

    public function current(): ?array
    {
        return $this->current?->rec;
    }

    public function key(): int
    {
        return $this->index;
    }

    public function valid(): bool
    {
        return $this->current !== null;
    }

    /** Byte offset in the .bin file where the current record starts (-1 if none). */
    public function offset(): int
    {
        return $this->recordStart ?? -1;
    }

    /** Total bytes consumed from the file (start of the next unread data). */
    public function position(): int
    {
        return $this->consumed;
    }

    public function rewind(): void
    {
        if ($this->file === null) {
            return;
        }
        $this->seek(0);
    }

    public function next(): void
    {
        if ($this->file === null) {
            return;
        }
        $this->current = $this->readNext();
        if ($this->current !== null) {
            $this->index++;
        }
    }

    /**
     * Jump to an absolute byte offset in the .bin file (e.g. from Pnt::offs or NumIndex::find())
     * and read the record that starts there.
     */
    public function seek(int $offset): void
    {
        if ($this->file === null) {
            throw new RuntimeException('cannot seek: stream is closed');
        }
        if ($offset < 0) {
            throw new ValueError('seek offset must not be negative');
        }

        fseek($this->file, $offset);
        $this->buffer = '';
        $this->bufferStart = $offset;
        $this->pos = 0;
        $this->eof = false;
        $this->index = 0;
        $this->consumed = $offset;
        $this->current = $this->readNext();
    }

    public function close(): void
    {
        if ($this->file === null) {
            return;
        }
        fclose($this->file);
        $this->file = null;
        // Don't serve stale records after the stream is closed.
        $this->current = null;
        $this->recordStart = null;
    }

    public function __destruct()
    {
        $this->close();
    }

    private function readNext(): ?Decoded
    {
        while (true) {
            if ($this->avail() >= 2) {
                // A record header is present; check whether its payload fits in the buffer.
                $recLen = FdtBinReader::u16($this->buffer, $this->pos);

                if ($this->avail() >= 2 + $recLen) {
                    // decode* returns buffer-relative offsets; shift them to file offsets.
                    $start = $this->bufferStart + $this->pos;
                    $decoded = $this->flat
                        ? $this->reader->decodeFlat($this->buffer, $this->pos, $this->fdt)
                        : $this->reader->decodeRecord($this->buffer, $this->pos, $this->fdt);

                    $this->consumed = $this->bufferStart + $decoded->next;
                    $this->pos += 2 + $recLen;
                    $this->recordStart = $start;
                    $this->compact();
                    return $decoded;
                }

                // Header read but payload incomplete: the file is truncated mid-record.
                if ($this->eof) {
                    throw new RuntimeException('truncated record in .bin file');
                }
            } else {
                // No (partial) header to complete — a clean end of file, not corruption.
                if ($this->eof) {
                    return null;
                }
            }

            $chunk = fread($this->file, self::CHUNK_SIZE);
            if ($chunk === false || $chunk === '') {
                $this->eof = true;
                continue; // re-check the buffer: the last chunk may have completed a record
            }
            $this->buffer .= $chunk;
        }
    }

    private function avail(): int
    {
        return strlen($this->buffer) - $this->pos;
    }

    /** Drop consumed bytes so the buffer doesn't grow unbounded. */
    private function compact(): void
    {
        if ($this->pos >= 4096 && $this->pos * 2 >= strlen($this->buffer)) {
            $this->bufferStart += $this->pos;
            $this->buffer = substr($this->buffer, $this->pos);
            $this->pos = 0;
        }
    }
}
