<?php
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

test('assert_same passes on equal values', function () {
    assert_same(2, 1 + 1);
});

test('start_server serves the home page', function () {
    $base = start_server();
    assert_same(200, (new Client($base))->get('index.php')->code);
});

test('seed_sample_data creates a doctor that get_doctor finds', function () {
    $out = seed_sample_data(db());
    assert_true(is_int($out['demo_doctor_id']), 'demo_doctor_id should be an int');
    $doc = get_doctor($out['demo_doctor_id']);
    assert_true((bool)$doc, 'get_doctor should find the demo doctor');
    assert_contains((string)$doc['bio'], 'https://');
});
