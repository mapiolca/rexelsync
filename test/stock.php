<?php

// Run with php -n test/stock.php so the stock client uses these transport doubles.
if (PHP_SAPI !== 'cli') {
	exit;
}
if (extension_loaded('curl')) {
	fwrite(STDERR, "Run this test with php -n.\n");
	exit(1);
}

require_once __DIR__.'/../class/rexelapi.class.php';
require_once __DIR__.'/../class/rexelsyncstock.class.php';

if (!function_exists('curl_init')) {
	foreach (array('CURLOPT_POST', 'CURLOPT_POSTFIELDS', 'CURLOPT_RETURNTRANSFER', 'CURLOPT_CONNECTTIMEOUT', 'CURLOPT_TIMEOUT', 'CURLOPT_HTTPHEADER', 'CURLINFO_HTTP_CODE') as $index => $option) {
		define($option, $index);
	}

	function curl_init(string $url): string
	{
		$GLOBALS['requests'][] = $url;
		return $url;
	}
	function curl_setopt_array(string $handle, array $options): bool { return true; }
	function curl_getinfo(string $handle, int $option): int { return 200; }
	function curl_error(string $handle): string { return ''; }
	function curl_close(string $handle): void {}
	function curl_exec(string $handle): string
	{
		return match ($handle) {
			'https://oauth.example.test' => '{"access_token":"fake"}',
			'https://api.example.test/external/productprices/productSalePrices' => '{"productDetails":[{"supplierCode":"ABC","supplierComRef":"42","clientNetPrice":12.5}]}',
			'https://api.example.test/external/stocks/positions' => json_encode(array('productDetails' => array(
				array('supplierCode' => 'ABC', 'supplierComRef' => '42') + $GLOBALS['stockFixture'],
			)), JSON_THROW_ON_ERROR),
			default => throw new RuntimeException('Unexpected outbound request'),
		};
	}
}

$config = array('base_url' => 'https://api.example.test', 'token_url' => 'https://oauth.example.test',
	'client_id' => 'fake', 'client_secret' => 'fake', 'token_resource' => 'fake', 'api_key' => 'fake', 'id_customer' => '0000001');
$keys = array_keys(RexelSyncStock::COMPONENTS);
$cases = array(
	array(array(2, 3, 7), array(2.0, 3.0, 7.0), 12.0),
	array(array(0, '0', 0.0), array(0.0, 0.0, 0.0), 0.0),
	array(array(0, null, '2,5'), array(0.0, null, 2.5), 2.5),
	array(array('n/a', 0, -2), array(null, 0.0, null), 0.0),
	array(array(null, null, array()), null, null),
);
foreach ($cases as $index => list($raw, $components, $total)) {
	$GLOBALS['stockFixture'] = array_combine($keys, $raw);
	$GLOBALS['requests'] = array();
	$result = (new RexelApi($config))->fetchProductPriceAndStock('ABC', '42', 1);
	if (($result['success'] ?? false) !== ($components !== null) || ($result['stock'] ?? null) !== $total
		|| ($components !== null && (array_values($result['stock_components']) !== $components || $result['price'] !== 12.5))
		|| count($GLOBALS['requests']) !== 3) {
		throw new RuntimeException('Unexpected stock or request count for fixture '.$index);
	}
}

$zero = array('total' => 0.0, 'branch' => 0.0, 'clr' => 0.0, 'service' => 0.0, 'date' => 100);
if (RexelSyncStock::comparableTotal($zero) !== 0.0
	|| RexelSyncStock::comparableTotal(array_replace($zero, array('clr' => null))) !== null
	|| RexelSyncStock::comparableTotal(array_replace($zero, array('date' => 0, 'total' => 4.0))) !== null) {
	throw new RuntimeException('Complete zero, partial and legacy stocks must stay distinct');
}
echo "8 stock checks passed.\n";
