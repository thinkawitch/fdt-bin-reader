<?php
require_once dirname(__DIR__) . '/vendor/autoload.php';

use Thinkawitch\FdtBin\FdtBinReader;

$reader = new FdtBinReader();
$failures = 0;

// ---------------------------------------------------------------------------
// Part 1: memory stays flat while streaming big files (low limit on purpose).
// ---------------------------------------------------------------------------
ini_set('memory_limit', '64M');

foreach ([['fpreis', false], ['tsxref01', true]] as [$table, $flat]) {
    gc_collect_cycles();
    $base = memory_get_usage(true);
    $stream = $reader->open('examples', "$table.fdt", "$table.bin", $flat);
    $count = 0;
    foreach ($stream as $d) {
        $count++;
    }
    $peakDelta = (memory_get_peak_usage(true) - $base) / 1024 / 1024;
    echo str_pad($table, 12), ' streamed records=', $count, ' peak delta=', round($peakDelta, 2), ' MB', PHP_EOL;
}

// ---------------------------------------------------------------------------
// Part 2: correctness (needs room for loadWhole's full result).
// ---------------------------------------------------------------------------
ini_set('memory_limit', '512M');

// Streamed records must match loadWhole() exactly, for both flat and non-flat tables.
foreach (['vb' => false, 'prstame' => false, 'tsxref01' => true] as $table => $flat) {
    gc_collect_cycles();
    $whole = $reader->loadWhole('examples', "$table.fdt", "$table.bin", $flat);

    $stream = $reader->open('examples', "$table.fdt", "$table.bin", $flat);
    $rows = [];
    foreach ($stream as $decoded) {
        $rows[] = $decoded->rec;
    }
    $stream->close();

    $ok = $whole === $rows;
    echo str_pad($table, 12), ' stream count=', count($rows), ' match=', var_export($ok, true), PHP_EOL;
    if (!$ok) {
        $failures++;
    }
}

// rewind() must replay the same records from the start.
$stream = $reader->open('examples', 'vb.fdt', 'vb.bin');
$first = [];
foreach ($stream as $d) {
    $first[] = $d->rec;
}
$stream->rewind();
$same = true;
foreach ($stream as $i => $d) {
    if (!isset($first[$i]) || $first[$i] !== $d->rec) {
        $same = false;
        break;
    }
}
echo 'rewind replay match=', var_export($same, true), PHP_EOL;
if (!$same) {
    $failures++;
}

// seek() to a known record offset must return that exact record.
$stream = $reader->open('examples', 'vb.fdt', 'vb.bin');
foreach ($stream as $i => $d) {
    if ($i === 100) {
        break;
    }
}
$expectedOffset = $stream->offset();
$expectedRec = $stream->current()->rec;

$seeker = $reader->open('examples', 'vb.fdt', 'vb.bin');
$seeker->seek($expectedOffset);
$ok = $seeker->current() !== null && $seeker->current()->rec === $expectedRec && $seeker->offset() === $expectedOffset;
echo "seek(100th record) match=", var_export($ok, true), PHP_EOL;
if (!$ok) {
    $failures++;
}

// seek() to the very end must yield no records (clean EOF).
$stream = $reader->open('examples', 'vb.fdt', 'vb.bin');
foreach ($stream as $d) {
    // consume all
}
$endOffset = $stream->position();
$seeker = $reader->open('examples', 'vb.fdt', 'vb.bin');
$seeker->seek($endOffset);
$ok = $seeker->current() === null;
echo "seek(end) empty=", var_export($ok, true), PHP_EOL;
if (!$ok) {
    $failures++;
}

// close() must stop the stream from serving stale records.
$stream = $reader->open('examples', 'vb.fdt', 'vb.bin');
for ($i = 0; $i < 50; $i++) {
    if (!$stream->valid()) break;
    $stream->next();
}
$hadCurrent = $stream->current() !== null;
$stream->close();
$ok = $hadCurrent && $stream->current() === null && !$stream->valid();
echo 'close clears stale record=', var_export($ok, true), PHP_EOL;
if (!$ok) {
    $failures++;
}

// seek() on a closed stream must throw.
try {
    $stream = $reader->open('examples', 'vb.fdt', 'vb.bin');
    $stream->close();
    $stream->seek(0);
    echo "closed-seek throws=FALSE", PHP_EOL;
    $failures++;
} catch (RuntimeException) {
    echo 'closed-seek throws=true', PHP_EOL;
}

echo $failures === 0 ? 'ALL CHECKS PASSED' : "$failures CHECK(S) FAILED";
echo PHP_EOL;
