<?php
require_once dirname(__DIR__) . '/vendor/autoload.php';
use Thinkawitch\FdtBin\FdtBinReader;
ini_set('memory_limit', '200M');
gc_collect_cycles();

$reader = new FdtBinReader();
$pnt = $reader->parsePnt($reader->bytes('./', 'fpreis.pnt'), 14);
//print_r($pnt->offs);
// some record to seek at
$offset = $pnt->offs[1165440];

$stream = $reader->open('./', 'fpreis.fdt', 'fpreis.bin');
$stream->seek($offset);
$decoded = $stream->current(); // the record at that offset
print_r($decoded);

echo "Peak memory: " . round(memory_get_peak_usage(true) / 1024 / 1024, 2) . " MB" . PHP_EOL;
