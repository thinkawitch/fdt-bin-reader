<?php
require_once dirname(__DIR__) . '/vendor/autoload.php';
use Thinkawitch\FdtBin\FdtBinReader;
gc_collect_cycles();

$reader = new FdtBinReader();
$rows = $reader->loadWhole('./', 'vb.fdt', 'vb.bin');
//print_r($rows);

echo "Peak memory: " . round(memory_get_peak_usage(true) / 1024 / 1024, 2) . " MB" . PHP_EOL;
