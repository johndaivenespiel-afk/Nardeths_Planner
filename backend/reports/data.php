<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/report_data.php';
require_user('admin');
try { json_response(run_report(report_filters($_GET))); }
catch (Throwable $e) { error_log('Reports data: '.$e->getMessage()); json_response(['error'=>'Reports could not be loaded. Check the database connection and schema.'],500); }
