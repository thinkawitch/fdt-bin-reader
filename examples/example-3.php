<?php
require_once dirname(__DIR__) . '/vendor/autoload.php';
use Thinkawitch\FdtBin\FdtBinReader;

gc_collect_cycles();

$reader = new FdtBinReader();
// read records one by one, no memory usage
$stream = $reader->open('./', 'fpreis.fdt', 'fpreis.bin');
//$stream = $reader->open('./', 'tsxref01.fdt', 'tsxref01.bin', true);

// foreach
$c1 = 0;
foreach ($stream as $decoded) {
    $c1++;
}
print_r($decoded);
$stream->rewind();

// while
$decoded = $stream->current();
$c2 = $decoded !== null ? 1 : 0;
while ($decoded !== null) {
    $stream->next();
    $decoded = $stream->current();
    if ($decoded !== null) {
        $c2++;
    }
}

$stream->close();
echo "Total records: $c1 / $c2" . PHP_EOL;

echo "Peak memory: " . round(memory_get_peak_usage(true) / 1024 / 1024, 2) . " MB" . PHP_EOL;

