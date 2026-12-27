<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

require_user('admin');
$pdo = db();

$packages = $pdo->query(
    "SELECT package_id,name,description,price,is_active,image_path
     FROM packages
     WHERE name IN ('Basic Package','Standard Package','Premium Package')
     ORDER BY FIELD(name,'Basic Package','Standard Package','Premium Package')"
)->fetchAll();

$assign = $pdo->query(
    'SELECT package_id,service_id,quantity,inclusion_details FROM package_services'
)->fetchAll();

$services = $pdo->query(
    'SELECT service_id,name,description,category,price,is_active,is_customer_selectable,is_sample FROM services ORDER BY category,name'
)->fetchAll();

foreach ($packages as &$package) {
    $package['service_ids'] = [];
    $package['service_details'] = [];
}
unset($package);

$packagesById = [];
foreach ($packages as &$package) {
    $packagesById[(int) $package['package_id']] = &$package;
}
unset($package);

foreach ($assign as $assignment) {
    $packageId = (int) $assignment['package_id'];
    if (isset($packagesById[$packageId])) {
        $packagesById[$packageId]['service_ids'][] = (int) $assignment['service_id'];
        $packagesById[$packageId]['service_details'][] = $assignment;
    }
}

json_response(['packages' => $packages, 'services' => $services]);
