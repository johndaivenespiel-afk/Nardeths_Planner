<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
date_default_timezone_set('Asia/Manila');

function report_filters(array $input): array
{
    $today = new DateTimeImmutable('today');
    $period = (string)($input['period'] ?? 'month');
    if (!in_array($period, ['today', 'week', 'month', 'year', 'custom', 'all'], true)) $period = 'month';
    $from = $to = null;
    switch ($period) {
        case 'today': $from = $to = $today->format('Y-m-d'); break;
        case 'week': $from = $today->modify('monday this week')->format('Y-m-d'); $to = $today->modify('sunday this week')->format('Y-m-d'); break;
        case 'month': $from = $today->modify('first day of this month')->format('Y-m-d'); $to = $today->modify('last day of this month')->format('Y-m-d'); break;
        case 'year': $from = $today->setDate((int)$today->format('Y'), 1, 1)->format('Y-m-d'); $to = $today->setDate((int)$today->format('Y'), 12, 31)->format('Y-m-d'); break;
        case 'custom':
            $from = valid_report_date($input['from'] ?? null);
            $to = valid_report_date($input['to'] ?? null);
            if ($from && $to && $from > $to) [$from, $to] = [$to, $from];
            break;
    }
    $report = (string)($input['report'] ?? 'bookings');
    if (!in_array($report, ['bookings', 'payments', 'customers'], true)) $report = 'bookings';
    $status = (string)($input['status'] ?? '');
    if (!in_array($status, ['pending','approved','declined','completed','cancelled','unpaid','partial','paid','overdue','refunded'], true)) $status = '';
    $method = (string)($input['method'] ?? '');
    if (!in_array($method, ['cash','bank_transfer','gcash','maya','card','other'], true)) $method = '';
    return ['report'=>$report,'period'=>$period,'from'=>$from,'to'=>$to,'status'=>$status,'method'=>$method,
        'event_type'=>substr(trim((string)($input['event_type'] ?? '')),0,80)];
}

function valid_report_date(mixed $value): ?string
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : null;
}

function report_where(array $filters, string $column, array &$params): string
{
    $parts = ['b.is_sample=0'];
    if ($filters['from']) { $parts[] = "$column>=?"; $params[] = $filters['from']; }
    if ($filters['to']) { $parts[] = "$column<?"; $params[] = (new DateTimeImmutable($filters['to']))->modify('+1 day')->format('Y-m-d'); }
    if ($filters['event_type'] !== '') { $parts[] = 'b.event_type=?'; $params[] = $filters['event_type']; }
    return implode(' AND ', $parts);
}

function run_report(array $f): array
{
    $pdo = db(); $params = [];
    $where = report_where($f, 'b.created_at', $params);
    $statusValues = ['pending','approved','declined','completed','cancelled'];
    $options = [
        'statuses'=>$statusValues,
        'events'=>$pdo->query("SELECT DISTINCT event_type FROM bookings WHERE is_sample=0 ORDER BY event_type")->fetchAll(PDO::FETCH_COLUMN),
    ];
    $summary = []; $rows = []; $columns = [];

    if ($f['report'] === 'bookings') {
        $bookWhere = $where;
        if (in_array($f['status'], $statusValues, true)) { $bookWhere .= ' AND b.status=?'; $params[] = $f['status']; }
        $actualPaymentStatus="CASE WHEN b.total_amount<=COALESCE(pm.paid,0)+0.001 THEN 'paid' WHEN b.payment_due_date IS NOT NULL AND b.payment_due_date<CURDATE() THEN 'overdue' WHEN COALESCE(pm.paid,0)>0 THEN 'partial' ELSE 'unpaid' END";
        if (in_array($f['status'], ['unpaid','partial','paid','overdue'], true)) { $bookWhere .= ' AND '.$actualPaymentStatus.'=?'; $params[] = $f['status']; }
        $query = "SELECT b.booking_id,CONCAT('BK-',LPAD(b.booking_id,6,'0')) reference,c.full_name customer,c.phone,u.email,b.event_name,b.event_type,b.event_date,b.package_name_snapshot package_name,b.package_price_snapshot,b.total_amount,b.status,$actualPaymentStatus payment_status,b.created_at,
            COALESCE(pm.paid,0) paid,GREATEST(b.total_amount-COALESCE(pm.paid,0),0) balance
            FROM bookings b JOIN customers c ON c.customer_id=b.customer_id JOIN users u ON u.id=c.user_id
            LEFT JOIN (SELECT booking_id,SUM(amount) paid FROM payments WHERE payment_status='completed' GROUP BY booking_id) pm ON pm.booking_id=b.booking_id
            WHERE $bookWhere ORDER BY b.created_at DESC";
        $stmt=$pdo->prepare($query); $stmt->execute($params); $rows=$stmt->fetchAll();
        if ($rows) {
            $bookingIds=array_map('intval',array_column($rows,'booking_id'));
            $placeholders=implode(',',array_fill(0,count($bookingIds),'?'));
            $serviceStmt=$pdo->prepare("SELECT bs.booking_id,COALESCE(NULLIF(s.category,''),'Other') service_category,bs.service_name_snapshot,bs.quantity
                FROM booking_services bs LEFT JOIN services s ON s.service_id=bs.service_id
                WHERE bs.booking_id IN ($placeholders)
                ORDER BY bs.booking_id,service_category,bs.is_package_inclusion DESC,bs.service_name_snapshot");
            $serviceStmt->execute($bookingIds);
            $groupedServices=[];
            foreach($serviceStmt->fetchAll() as $service){
                $bookingId=(int)$service['booking_id'];
                $category=(string)$service['service_category'];
                $quantity=(int)$service['quantity'];
                $name=(string)$service['service_name_snapshot'].($quantity>1?' ×'.$quantity:'');
                $groupedServices[$bookingId][$category][]=$name;
            }
            foreach($rows as &$row){
                $serviceLines=[];
                $serviceGroups=[];
                foreach($groupedServices[(int)$row['booking_id']]??[] as $category=>$services){
                    $serviceLines[]=$category.': '.implode(', ',$services);
                    $serviceGroups[]=['category'=>$category,'services'=>$services];
                }
                $row['services']=implode("\n",$serviceLines);
                $row['service_groups']=$serviceGroups;
            }
            unset($row);
        }
        $columns=['reference'=>'Booking ref.','customer'=>'Customer','phone'=>'Phone','email'=>'Email','event_type'=>'Event','event_date'=>'Event date','package_name'=>'Package','services'=>'Selected services','total_amount'=>'Booking total','status'=>'Status','payment_status'=>'Payment status','created_at'=>'Created'];
        $counts=array_fill_keys($statusValues,0);
        $countStmt=$pdo->prepare("SELECT b.status,COUNT(*) n FROM bookings b LEFT JOIN (SELECT booking_id,SUM(amount) paid FROM payments WHERE payment_status='completed' GROUP BY booking_id) pm ON pm.booking_id=b.booking_id WHERE $bookWhere GROUP BY b.status"); $countStmt->execute($params);
        foreach($countStmt->fetchAll() as $r) $counts[$r['status']]=(int)$r['n'];
        $summary=['total'=>array_sum($counts),'pending'=>$counts['pending'],'approved'=>$counts['approved'],'declined'=>$counts['declined'],'completed'=>$counts['completed'],'cancelled'=>$counts['cancelled'],'booking_value'=>array_sum(array_map(fn($r)=>(float)$r['total_amount'],$rows))];
    } elseif ($f['report'] === 'payments') {
        $paymentBaseFilters=$f; $paymentBaseFilters['from']=null; $paymentBaseFilters['to']=null;
        $payParams=[]; $payWhere=report_where($paymentBaseFilters,'b.created_at',$payParams);
        if ($f['status']) { $payWhere.=' AND p.payment_status=?'; $payParams[]=$f['status']; }
        if ($f['method']) { $payWhere.=' AND p.payment_method=?'; $payParams[]=$f['method']; }
        if ($f['from']) { $payWhere.=' AND p.payment_date>=?'; $payParams[]=$f['from']; }
        if ($f['to']) { $payWhere.=' AND p.payment_date<?'; $payParams[]=(new DateTimeImmutable($f['to']))->modify('+1 day')->format('Y-m-d'); }
        $payWhere .= " AND b.status NOT IN ('declined','cancelled')";
        $stmt=$pdo->prepare("SELECT p.payment_id,CONCAT('PM-',LPAD(p.payment_id,6,'0')) reference,p.reference_note,CONCAT('BK-',LPAD(b.booking_id,6,'0')) booking_ref,c.full_name customer,p.amount,p.payment_method,p.payment_date,p.payment_status,b.status booking_status,COALESCE(u.username,'—') recorded_by FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN customers c ON c.customer_id=p.customer_id JOIN users u ON u.id=p.recorded_by WHERE $payWhere ORDER BY p.payment_date DESC");
        $stmt->execute($payParams); $rows=$stmt->fetchAll();
        $columns=['reference'=>'Payment ref.','reference_note'=>'Transaction note','booking_ref'=>'Booking ref.','customer'=>'Customer','amount'=>'Amount','payment_method'=>'Method','payment_date'=>'Payment date','payment_status'=>'Payment status','recorded_by'=>'Recorded by'];
        $completed=array_filter($rows,fn($r)=>$r['payment_status']==='completed');
        $summary=['collected'=>array_sum(array_map(fn($r)=>(float)$r['amount'],$completed)),'completed_payments'=>count($completed),'transactions'=>count($rows),'refunded'=>count(array_filter($rows,fn($r)=>$r['payment_status']==='refunded'))];
        $balParams=[]; $balWhere=report_where($f,'b.created_at',$balParams);
        $bal=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN b.total_amount>COALESCE(px.paid,0)+0.001 AND COALESCE(px.paid,0)<=0 THEN 1 ELSE 0 END),0) unpaid_count,COALESCE(SUM(CASE WHEN COALESCE(px.paid,0)>0 AND b.total_amount>COALESCE(px.paid,0)+0.001 THEN 1 ELSE 0 END),0) partial_count,COALESCE(SUM(GREATEST(b.total_amount-COALESCE(px.paid,0),0)),0) balance FROM bookings b LEFT JOIN (SELECT booking_id,SUM(amount) paid FROM payments WHERE payment_status='completed' GROUP BY booking_id) px ON px.booking_id=b.booking_id WHERE $balWhere AND b.status NOT IN ('declined','cancelled')"); $bal->execute($balParams);$buckets=$bal->fetch();
        $summary['partial_bookings']=(int)$buckets['partial_count'];$summary['unpaid_bookings']=(int)$buckets['unpaid_count'];$summary['outstanding']=(float)$buckets['balance'];
    } elseif ($f['report'] === 'customers') {
        $customerDate=[]; $customerParams=[];
        if ($f['from']) {$customerDate[]='c.created_at>=?';$customerParams[]=$f['from'];}
        if ($f['to']) {$customerDate[]='c.created_at<?';$customerParams[]=(new DateTimeImmutable($f['to']))->modify('+1 day')->format('Y-m-d');}
        $having=[];
        if (in_array($f['status'],['unpaid','partial','paid','overdue'],true)) {$having[]='MAX(CASE WHEN b.payment_status=? THEN 1 ELSE 0 END)=1';$customerParams[]=$f['status'];}
        $stmt=$pdo->prepare("SELECT c.customer_id,c.full_name customer,c.phone,u.email,c.created_at,COUNT(DISTINCT b.booking_id) bookings,COALESCE(SUM(b.total_amount),0) booking_value,COALESCE(SUM(CASE WHEN p.payment_status='completed' THEN p.amount ELSE 0 END),0) paid,GREATEST(COALESCE(SUM(DISTINCT b.total_amount),0)-COALESCE(SUM(CASE WHEN p.payment_status='completed' THEN p.amount ELSE 0 END),0),0) balance FROM customers c JOIN users u ON u.id=c.user_id LEFT JOIN bookings b ON b.customer_id=c.customer_id AND b.is_sample=0 LEFT JOIN payments p ON p.booking_id=b.booking_id WHERE u.is_sample=0 ".($customerDate?' AND '.implode(' AND ',$customerDate):'')." GROUP BY c.customer_id ".($having?' HAVING '.implode(' AND ',$having):'')." ORDER BY c.created_at DESC");
        $stmt->execute($customerParams);$rows=$stmt->fetchAll();
        // Compute balances without joins that multiply booking totals by payment rows.
        foreach($rows as &$r){$st=$pdo->prepare("SELECT COALESCE(SUM(b.total_amount),0) total,COALESCE(SUM(GREATEST(b.total_amount-COALESCE(p.paid,0),0)),0) balance,COUNT(DISTINCT b.booking_id) reservations FROM bookings b LEFT JOIN (SELECT booking_id,SUM(amount) paid FROM payments WHERE payment_status='completed' GROUP BY booking_id) p ON p.booking_id=b.booking_id WHERE b.customer_id=? AND b.is_sample=0 AND b.status NOT IN ('declined','cancelled')" );$st->execute([$r['customer_id']]);$detail=$st->fetch();$r['booking_value']=$detail['total'];$r['balance']=$detail['balance'];$r['bookings']=$detail['reservations'];}unset($r);
        $columns=['customer'=>'Customer','phone'=>'Phone','email'=>'Email','created_at'=>'Registered','bookings'=>'Bookings','booking_value'=>'Booking value','paid'=>'Payments made','balance'=>'Outstanding'];
        $all=(int)$pdo->query('SELECT COUNT(*) FROM customers c JOIN users u ON u.id=c.user_id WHERE u.is_sample=0')->fetchColumn();
        $summary=['registered'=>$all,'new_in_period'=>count(array_filter($rows,function($r)use($f){return (!$f['from']||substr($r['created_at'],0,10)>=$f['from'])&&(!$f['to']||substr($r['created_at'],0,10)<=$f['to']);})),'with_reservations'=>count(array_filter($rows,fn($r)=>(int)$r['bookings']>0)),'with_balance'=>count(array_filter($rows,fn($r)=>(float)$r['balance']>0))];
    }
    return ['report'=>$f['report'],'filters'=>$f,'summary'=>$summary,'columns'=>$columns,'rows'=>$rows,'options'=>$options];
}
