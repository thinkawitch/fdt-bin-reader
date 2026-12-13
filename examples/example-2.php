<?php
require_once dirname(__DIR__) . '/vendor/autoload.php';
use Thinkawitch\FdtBin\FdtBinReader;
ini_set('memory_limit', '1500M');
gc_collect_cycles();

$reader = new FdtBinReader();
$rows = $reader->loadWhole('./', 'fpreis.fdt', 'fpreis.bin');
//$rows = $reader->loadWhole('./', 'tsxref01.fdt', 'tsxref01.bin', true);
print_r($rows);

echo "Peak memory: " . round(memory_get_peak_usage(true) / 1024 / 1024, 2) . " MB" . PHP_EOL;
