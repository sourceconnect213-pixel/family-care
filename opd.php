<?php
// The OPD page is the department page of the walk-in specialty
require __DIR__ . '/includes/functions.php';
$specialtyId = opd_specialty_id() ?? 0;
require __DIR__ . '/specialty.php';
