<?php
$url = "https://graph.facebook.com/";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);

echo "HTTP Status: " . curl_getinfo($ch, CURLINFO_HTTP_CODE) . PHP_EOL;
echo "cURL Error: " . curl_error($ch) . PHP_EOL;

var_dump($response);

curl_close($ch);
