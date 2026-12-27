<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

try {
    $pdo = db();
    $packages = $pdo->query('SELECT package_id,name,description,image_path,price FROM packages WHERE is_active=1 ORDER BY price,package_id')->fetchAll();
    $inclusions = $pdo->query("SELECT ps.package_id,ps.service_id,ps.quantity,ps.inclusion_details,s.name,s.category FROM package_services ps JOIN services s ON s.service_id=ps.service_id WHERE s.is_active=1 AND s.is_sample=0 ORDER BY s.category,s.name")->fetchAll();
    $byPackage = [];
    foreach ($inclusions as $inclusion) {
        $packageId = (int)$inclusion['package_id'];
        $label = $inclusion['name'];
        if ((int)$inclusion['quantity'] > 1) $label .= ' ×' . (int)$inclusion['quantity'];
        if ($inclusion['inclusion_details']) $label .= ' — ' . $inclusion['inclusion_details'];
        $byPackage[$packageId][(string)$inclusion['category']][] = ['service_id' => (int)$inclusion['service_id'], 'label' => $label];
    }
    foreach ($packages as &$package) {
        $items = $byPackage[(int)$package['package_id']] ?? [];
        $flatItems = [];
        $serviceIds = [];
        foreach ($items as $category => $categoryItems) {
            foreach ($categoryItems as $item) {
                $flatItems[] = $item['label'];
                $serviceIds[] = $item['service_id'];
            }
        }
        $package['services_csv'] = implode('||', $flatItems);
        $package['service_ids_csv'] = implode(',', $serviceIds);
        $package['service_groups'] = $items;
    }
    unset($package);
    json_response(['packages' => $packages]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    json_response(['error' => 'Packages are temporarily unavailable.'], 500);
}
