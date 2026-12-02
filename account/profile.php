<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();

if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn']) {
    header("Location: /auth/login.php");
    exit;
}

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/returns_helpers.php';
require_once __DIR__ . '/../includes/media.php';
ensure_returns_schema($conn);

$email  = $_SESSION['email']  ?? '';
$userId = $_SESSION['userId'] ?? 0;

$customer = ['first_name'=>'','last_name'=>'','email'=>$email,'phone'=>'','birthday'=>'','gender'=>'','province'=>'','city'=>''];

if ($email) {
    $stmt = $conn->prepare("SELECT first_name, last_name, phone, birthday, gender, province, city FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->bind_result($fn,$ln,$ph,$bd,$gn,$pv,$cy);
    if ($stmt->fetch()) {
        $customer = array_merge($customer, ['first_name'=>$fn,'last_name'=>$ln,'phone'=>$ph,'birthday'=>$bd,'gender'=>strtolower($gn),'province'=>$pv,'city'=>$cy]);
        $_SESSION = array_merge($_SESSION, ['first_name'=>$fn,'last_name'=>$ln,'phone'=>$ph,'birthday'=>$bd,'gender'=>strtolower($gn),'province'=>$pv,'city'=>$cy]);
    }
    $stmt->close();
}

// Product image resolution now shared via includes/media.php's product_image_url().
// ─────────────────────────────────────────────────────────────────────────────

$orders = []; $returns = []; $orderCount = 0; $returnCount = 0;
$statusCounts = ['Pending'=>0,'Processing'=>0,'Shipped'=>0,'Delivered'=>0,'Cancelled'=>0,'Returns'=>0];

if ($userId) {
    $orderStmt = $conn->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY order_date DESC");
    $orderStmt->bind_param("i", $userId);
    $orderStmt->execute();
    $orderResult = $orderStmt->get_result();
    while ($order = $orderResult->fetch_assoc()) {
        $oid = $order['id'];
        $itemStmt = $conn->prepare("SELECT oi.quantity, oi.price, p.name, p.image FROM order_items oi JOIN products p ON oi.product_id = p.id WHERE oi.order_id = ?");
        $itemStmt->bind_param("i", $oid);
        $itemStmt->execute();
        $itemResult = $itemStmt->get_result();
        $items = [];
        while ($item = $itemResult->fetch_assoc()) {
            $items[] = [
                'name'  => $item['name'],
                'qty'   => (int)$item['quantity'],
                'price' => (float)$item['price'],
                'image' => product_image_url($item['image']),  // ← FIXED
            ];
        }
        $itemStmt->close();
        $sc = strtolower($order['status']);
        if (!isset($statusCounts[$order['status']])) $statusCounts[$order['status']] = 0;
        $statusCounts[$order['status']]++;
        $orders[] = [
            'id'               => $order['order_code'],
            'date'             => date('F j, Y', strtotime($order['order_date'])),
            'status'           => $order['status'],
            'status_class'     => $sc,
            'shipping_address' => ($order['address']??'').', '.($order['city']??'').', '.($order['province']??''),
            'items'            => $items,
            'subtotal'         => (float)$order['subtotal'],
            'shipping'         => (float)$order['shipping_fee'],
            'total'            => (float)$order['total'],
            'tracking'         => ['lat'=>14.6,'lng'=>121.0,'status'=>$sc,'progress'=>$order['status']=='Delivered'?100:($order['status']=='Shipped'?50:10)],
        ];
    }
    $orderStmt->close();
    $orderCount = count($orders);

    $retStmt = $conn->prepare("SELECT order_id,status,reason,request_date,response_date,IFNULL(response_date,request_date) AS updated_at FROM return_requests WHERE user_id=? ORDER BY IFNULL(response_date,request_date) DESC");
    if ($retStmt) {
        $retStmt->bind_param("i", $userId);
        $retStmt->execute();
        $retResult = $retStmt->get_result();
        while ($row = $retResult->fetch_assoc()) { $returnCount++; $returns[] = $row; }
        $retStmt->close();
    }
}

$addressCount = 0;
if ($userId) {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM addresses WHERE user_id=?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $stmt->bind_result($addressCount);
    $stmt->fetch();
    $stmt->close();
}

$conn->close();
$statusCounts['All']     = $orderCount;
$statusCounts['Returns'] = $returnCount;

$initials = strtoupper(substr($customer['first_name']?:'U',0,1).substr($customer['last_name']?:'S',0,1));
$fullName  = htmlspecialchars(trim(($customer['first_name']?:'User').' '.($customer['last_name']?:'Account')));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Orders — Bigasify</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">
<style>
:root {
  --rice:   #f9f3e8;
  --husk:   #efe5cf;
  --straw:  #d4b483;
  --grain:  #b8892a;
  --bark:   #7a4f1e;
  --earth:  #2c1a0e;
  --leaf:   #3d6b35;
  --moss:   #2a5024;
  --fog:    #f5f0e8;
  --smoke:  #ede5d8;
  --ash:    #7a6a58;
  --char:   #4a3828;
  --white:  #ffffff;
  --ff: 'Inter', Arial, sans-serif;
  --ease: cubic-bezier(.16,1,.3,1);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
html{scroll-behavior:smooth;}
body{font-family:var(--ff);background:var(--rice);color:var(--earth);-webkit-font-smoothing:antialiased;font-size:15px;line-height:1.6;overflow-x:hidden;}
img{display:block;max-width:100%;}
a{text-decoration:none;color:inherit;}
button{font-family:inherit;cursor:pointer;border:none;background:none;}
::-webkit-scrollbar{width:5px;}
::-webkit-scrollbar-track{background:var(--husk);}
::-webkit-scrollbar-thumb{background:var(--straw);border-radius:3px;}

.wrap{max-width:1280px;margin:0 auto;padding:0 48px;}

/* ── HEADER ── */
.site-header{position:sticky;top:0;z-index:500;background:rgba(249,243,232,.97);backdrop-filter:blur(16px) saturate(200%);box-shadow:0 1px 0 rgba(180,140,80,.15),0 4px 24px rgba(44,26,14,.07);}
.header-inner{display:flex;align-items:center;height:72px;}
.logo{display:flex;align-items:center;gap:12px;margin-right:auto;}
.logo-mark{width:42px;height:42px;background:linear-gradient(145deg,var(--grain),var(--bark));border-radius:12px;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(122,79,30,.35);flex-shrink:0;}
.logo-mark svg{width:22px;height:22px;fill:#fff;}
.logo-name{font-size:1.3rem;font-weight:800;color:var(--earth);letter-spacing:-.3px;display:block;}
.logo-tagline{font-size:10px;font-weight:600;letter-spacing:1.5px;text-transform:uppercase;color:var(--ash);display:block;margin-top:1px;}
.main-nav{display:flex;align-items:center;gap:2px;margin-right:24px;}
.main-nav a{font-size:14px;font-weight:600;color:var(--char);padding:8px 16px;border-radius:8px;transition:background .2s,color .2s;}
.main-nav a:hover{background:var(--husk);color:var(--earth);}
.nav-actions{display:flex;align-items:center;gap:6px;}
.hdr-btn{position:relative;width:40px;height:40px;background:var(--husk);border:1px solid rgba(180,140,80,.2);border-radius:10px;display:flex;align-items:center;justify-content:center;color:var(--char);transition:background .2s,border-color .2s,transform .15s;text-decoration:none;}
.hdr-btn:hover{background:var(--smoke);border-color:var(--straw);transform:translateY(-1px);}
.hdr-btn svg{width:18px;height:18px;}

/* ── PAGE HERO ── */
.page-hero{background:var(--earth);position:relative;overflow:hidden;padding:48px 0 40px;}
.page-hero::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse 70% 80% at 50% 110%,rgba(184,137,42,.22) 0%,transparent 70%);}
.page-hero-inner{position:relative;z-index:1;display:flex;align-items:center;gap:24px;}
.avatar-circle{width:64px;height:64px;background:linear-gradient(145deg,var(--grain),var(--bark));border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.4rem;font-weight:800;color:#fff;flex-shrink:0;box-shadow:0 6px 20px rgba(122,79,30,.4);}
.hero-text h1{font-size:clamp(1.5rem,2.8vw,2.2rem);font-weight:800;color:#fff;line-height:1.1;letter-spacing:-.5px;margin-bottom:4px;}
.hero-text p{font-size:13px;color:rgba(255,255,255,.5);font-weight:400;}
.hero-stats{display:flex;align-items:center;gap:28px;margin-left:auto;}
.hstat{text-align:center;}
.hstat-num{font-size:1.5rem;font-weight:800;color:#fff;line-height:1;}
.hstat-lbl{font-size:10px;font-weight:600;letter-spacing:1.2px;text-transform:uppercase;color:rgba(255,255,255,.4);margin-top:3px;}
.hstat-div{width:1px;height:36px;background:rgba(255,255,255,.1);}

/* ── BREADCRUMB ── */
.breadcrumb-bar{background:var(--white);border-bottom:1px solid var(--smoke);}
.breadcrumb-inner{display:flex;align-items:center;gap:8px;height:44px;font-size:12.5px;font-weight:500;color:var(--ash);}
.breadcrumb-inner a{color:var(--ash);transition:color .2s;}
.breadcrumb-inner a:hover{color:var(--grain);}
.breadcrumb-sep{opacity:.4;font-size:10px;}
.breadcrumb-cur{color:var(--earth);font-weight:600;}

/* ── PAGE BODY ── */
.page-body{padding:36px 0 96px;}
.page-layout{display:grid;grid-template-columns:240px 1fr;gap:28px;align-items:start;}

/* ── SIDEBAR NAV ── */
.sidebar{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;overflow:hidden;position:sticky;top:88px;}
.sidebar-section{padding:20px 16px 8px;font-size:10px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:var(--ash);}
.sidebar-link{display:flex;align-items:center;gap:10px;padding:11px 16px;font-size:13.5px;font-weight:600;color:var(--char);border-radius:10px;margin:2px 8px;transition:background .2s,color .2s;}
.sidebar-link:hover{background:var(--husk);color:var(--earth);}
.sidebar-link.active{background:rgba(184,137,42,.1);color:var(--grain);}
.sidebar-link i{width:16px;text-align:center;font-size:13px;opacity:.7;}
.sidebar-link.active i{opacity:1;}
.sidebar-divider{height:1px;background:var(--smoke);margin:8px 16px;}
.sidebar-logout{display:flex;align-items:center;gap:10px;padding:12px 16px;margin:8px;font-size:13px;font-weight:600;color:var(--ash);border-radius:10px;transition:background .2s,color .2s;cursor:pointer;}
.sidebar-logout:hover{background:#fde8e8;color:#c62828;}

/* ── MAIN CONTENT ── */
.main-content{}
.content-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;overflow:hidden;margin-bottom:20px;}
.content-card:last-child{margin-bottom:0;}

/* ── FILTER TABS ── */
.filter-bar{display:flex;align-items:center;gap:6px;padding:16px 20px;border-bottom:1px solid var(--smoke);overflow-x:auto;flex-wrap:nowrap;}
.filter-tab{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:100px;font-size:12.5px;font-weight:600;color:var(--ash);background:transparent;border:1.5px solid var(--smoke);white-space:nowrap;cursor:pointer;transition:background .2s,border-color .2s,color .2s;}
.filter-tab:hover{background:var(--husk);border-color:var(--straw);color:var(--earth);}
.filter-tab.active{background:var(--earth);border-color:var(--earth);color:#fff;}
.filter-tab .cnt{font-size:10px;font-weight:700;background:rgba(255,255,255,.25);padding:1px 6px;border-radius:100px;line-height:1.4;}
.filter-tab:not(.active) .cnt{background:var(--husk);color:var(--ash);}

/* ── ORDER CARD ── */
.orders-wrap{padding:16px;}
.order-card{background:var(--fog);border:1px solid var(--smoke);border-radius:16px;margin-bottom:14px;overflow:hidden;transition:box-shadow .25s;}
.order-card:last-child{margin-bottom:0;}
.order-card:hover{box-shadow:0 8px 32px rgba(44,26,14,.09);}
.order-card-head{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;background:var(--white);border-bottom:1px solid var(--smoke);}
.order-id{font-size:13.5px;font-weight:800;color:var(--earth);}
.order-date-line{font-size:11.5px;color:var(--ash);font-weight:500;margin-top:2px;display:flex;align-items:center;gap:6px;}
.order-status-pill{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;padding:4px 12px;border-radius:100px;}
.status-pending{background:rgba(184,137,42,.1);color:var(--bark);border:1px solid rgba(184,137,42,.25);}
.status-processing{background:rgba(42,80,36,.1);color:var(--moss);border:1px solid rgba(42,80,36,.2);}
.status-shipped{background:rgba(29,100,150,.1);color:#1d6496;border:1px solid rgba(29,100,150,.2);}
.status-delivered{background:rgba(61,107,53,.1);color:var(--leaf);border:1px solid rgba(61,107,53,.2);}
.status-cancelled{background:rgba(200,40,40,.08);color:#c82828;border:1px solid rgba(200,40,40,.18);}

/* ── ORDER ITEMS ── */
.order-items-list{padding:12px 16px;display:flex;flex-direction:column;gap:10px;}
.order-item-row{display:grid;grid-template-columns:52px 1fr auto;gap:12px;align-items:center;}
.oi-img{width:52px;height:52px;border-radius:10px;object-fit:cover;background:var(--smoke);border:1px solid var(--smoke);}
.oi-name{font-size:13px;font-weight:700;color:var(--earth);margin-bottom:3px;}
.oi-meta{font-size:11.5px;color:var(--ash);font-weight:500;}
.oi-price{font-size:13px;font-weight:800;color:var(--earth);white-space:nowrap;text-align:right;}
.oi-unit{font-size:10.5px;color:var(--ash);text-align:right;margin-top:1px;}

/* ── ORDER TOTALS ── */
.order-totals{padding:12px 18px;border-top:1px solid var(--smoke);display:flex;flex-direction:column;gap:4px;}
.tot-row{display:flex;justify-content:space-between;font-size:12.5px;color:var(--ash);font-weight:500;}
.tot-row.grand{font-size:14px;font-weight:800;color:var(--earth);border-top:1px solid var(--smoke);padding-top:8px;margin-top:4px;}

/* ── ORDER ACTIONS ── */
.order-actions-bar{padding:12px 16px;border-top:1px solid var(--smoke);display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.btn-act{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:700;padding:8px 16px;border-radius:10px;cursor:pointer;transition:background .2s,transform .15s,box-shadow .2s;border:none;}
.btn-act:hover:not(:disabled){transform:translateY(-1px);}
.btn-act:disabled{opacity:.45;cursor:not-allowed;}
.btn-cancel{background:#fde8e8;color:#c62828;border:1px solid rgba(198,40,40,.2);}
.btn-cancel:hover:not(:disabled){background:#fbd5d5;box-shadow:0 4px 12px rgba(198,40,40,.15);}
.btn-contact{background:rgba(29,100,150,.08);color:#1d6496;border:1px solid rgba(29,100,150,.2);}
.btn-contact:hover:not(:disabled){background:rgba(29,100,150,.14);}
.btn-track{background:rgba(184,137,42,.1);color:var(--bark);border:1px solid rgba(184,137,42,.25);}
.btn-track:hover:not(:disabled){background:rgba(184,137,42,.18);}
.btn-return{background:rgba(122,79,30,.08);color:var(--bark);border:1px solid rgba(122,79,30,.2);}
.btn-return:hover:not(:disabled){background:rgba(122,79,30,.14);}
.btn-receipt{background:var(--earth);color:var(--rice);border:1px solid transparent;}
.btn-receipt:hover:not(:disabled){background:var(--bark);box-shadow:0 4px 12px rgba(44,26,14,.2);}
.btn-review{background:rgba(184,137,42,.1);color:var(--bark);border:1px solid rgba(184,137,42,.2);font-size:11.5px;padding:5px 12px;border-radius:8px;cursor:pointer;}
.btn-review:hover{background:rgba(184,137,42,.18);}
.btn-info-dis{background:var(--fog);color:var(--ash);border:1px solid var(--smoke);cursor:not-allowed;opacity:.6;}

/* ── EMPTY STATE ── */
.empty-state{text-align:center;padding:56px 20px;}
.empty-state .ei{font-size:2.5rem;opacity:.25;display:block;margin-bottom:14px;}
.empty-state h4{font-size:1.05rem;font-weight:700;color:var(--char);margin-bottom:6px;}
.empty-state p{font-size:13px;color:var(--ash);line-height:1.6;}

/* ── RETURNS ── */
.returns-section{display:none;}
.returns-header{padding:20px 20px 16px;border-bottom:1px solid var(--smoke);display:flex;align-items:center;justify-content:space-between;}
.returns-header h3{font-size:1rem;font-weight:800;color:var(--earth);}
.returns-header p{font-size:12px;color:var(--ash);margin-top:2px;}
.returns-list{padding:16px;display:flex;flex-direction:column;gap:12px;}
.return-card{background:var(--fog);border:1px solid var(--smoke);border-radius:14px;padding:16px 18px;}
.return-card-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;}
.return-badge{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;padding:4px 12px;border-radius:100px;}
.return-requested{background:rgba(184,137,42,.1);color:var(--bark);border:1px solid rgba(184,137,42,.25);}
.return-approved{background:rgba(61,107,53,.1);color:var(--moss);border:1px solid rgba(61,107,53,.2);}
.return-rejected{background:rgba(200,40,40,.08);color:#c82828;border:1px solid rgba(200,40,40,.18);}
.return-processing{background:rgba(29,100,150,.1);color:#1d6496;border:1px solid rgba(29,100,150,.2);}
.return-date{font-size:11.5px;color:var(--ash);font-weight:500;}
.return-order-id{font-size:13px;font-weight:700;color:var(--earth);margin-bottom:6px;}
.return-reason{font-size:13px;color:var(--char);line-height:1.6;font-weight:400;}

/* ── MODALS ── */
.modal-overlay{position:fixed;inset:0;background:rgba(44,26,14,.6);backdrop-filter:blur(6px);z-index:900;display:none;align-items:center;justify-content:center;padding:20px;}
.modal-overlay.open{display:flex;}
.modal-box{background:var(--white);border-radius:20px;width:560px;max-width:96vw;max-height:88vh;display:flex;flex-direction:column;animation:mSlideUp .35s var(--ease);box-shadow:0 40px 80px rgba(44,26,14,.3);overflow:hidden;}
@keyframes mSlideUp{from{transform:translateY(40px);opacity:0}to{transform:none;opacity:1}}
.modal-head{background:var(--earth);padding:22px 24px;display:flex;align-items:flex-start;justify-content:space-between;flex-shrink:0;}
.modal-head-title{font-size:1.05rem;font-weight:800;color:#fff;line-height:1.3;}
.modal-head-sub{font-size:12px;color:rgba(255,255,255,.5);margin-top:3px;}
.modal-close-btn{width:30px;height:30px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.15);border-radius:8px;display:flex;align-items:center;justify-content:center;color:rgba(255,255,255,.7);font-size:13px;cursor:pointer;flex-shrink:0;margin-left:12px;transition:background .2s;}
.modal-close-btn:hover{background:rgba(255,255,255,.2);}
.modal-body{flex:1;overflow-y:auto;padding:20px;}

/* Receipt table */
.receipt-table{width:100%;border-collapse:collapse;font-size:13.5px;}
.receipt-table th{text-align:left;padding:10px 0;font-size:11px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:var(--ash);border-bottom:1.5px solid var(--smoke);}
.receipt-table th:not(:first-child){text-align:right;}
.receipt-table td{padding:13px 0;border-bottom:1px solid var(--smoke);vertical-align:middle;}
.receipt-table td:not(:first-child){text-align:right;}
.receipt-table tfoot td{font-weight:800;font-size:1.1rem;color:var(--earth);padding-top:16px;border-bottom:none;border-top:2px solid var(--smoke);}
.receipt-address{display:flex;align-items:flex-start;gap:8px;background:var(--fog);border:1px solid var(--smoke);border-radius:10px;padding:12px 14px;margin-bottom:16px;font-size:13px;color:var(--char);}
.receipt-address i{color:var(--grain);margin-top:2px;flex-shrink:0;}

/* Review modal */
.star-row{display:flex;gap:6px;margin:12px 0 16px;}
.star{font-size:28px;color:var(--smoke);cursor:pointer;transition:color .15s;}
.star.filled{color:var(--grain);}
.modal-textarea{width:100%;background:var(--fog);border:1.5px solid var(--smoke);border-radius:12px;padding:12px 14px;font-family:var(--ff);font-size:14px;color:var(--earth);outline:none;resize:vertical;min-height:120px;transition:border-color .2s;}
.modal-textarea:focus{border-color:var(--grain);}
.modal-label{font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--char);display:block;margin-bottom:6px;}
.btn-modal-submit{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;background:var(--earth);color:var(--rice);font-family:var(--ff);font-size:14px;font-weight:700;padding:14px;border-radius:12px;border:none;cursor:pointer;margin-top:16px;transition:background .2s,transform .15s;}
.btn-modal-submit:hover{background:var(--bark);transform:translateY(-1px);}

/* Tracking */
.tracking-steps{display:flex;justify-content:space-between;align-items:flex-start;margin:20px 0 0;position:relative;}
.tracking-steps::before{content:'';position:absolute;top:16px;left:12px;right:12px;height:2px;background:var(--smoke);z-index:0;}
.track-step{display:flex;flex-direction:column;align-items:center;gap:6px;position:relative;z-index:1;flex:1;}
.track-step-ico{width:32px;height:32px;border-radius:50%;background:var(--fog);border:2px solid var(--smoke);display:flex;align-items:center;justify-content:center;font-size:13px;color:var(--ash);transition:background .3s,border-color .3s,color .3s;}
.track-step.done .track-step-ico{background:var(--moss);border-color:var(--moss);color:#fff;}
.track-step.active .track-step-ico{background:var(--grain);border-color:var(--grain);color:#fff;}
.track-step-lbl{font-size:11px;font-weight:600;color:var(--ash);text-align:center;}
.track-step.done .track-step-lbl,.track-step.active .track-step-lbl{color:var(--earth);}
.track-progress-bar{height:5px;background:var(--smoke);border-radius:3px;margin-bottom:4px;overflow:hidden;}
.track-progress-fill{height:100%;background:linear-gradient(90deg,var(--moss),var(--grain));border-radius:3px;transition:width .6s var(--ease);}
.tracking-info-box{background:var(--fog);border:1px solid var(--smoke);border-radius:12px;padding:14px 16px;margin-top:16px;display:flex;flex-direction:column;gap:6px;font-size:13px;}
.tracking-info-row{display:flex;gap:10px;align-items:flex-start;}
.ti-lbl{font-weight:600;color:var(--char);min-width:80px;flex-shrink:0;}
.ti-val{color:var(--ash);}
#map{height:200px;border-radius:12px;overflow:hidden;margin-top:14px;border:1px solid var(--smoke);}

/* Return modal */
.return-form-note{background:rgba(184,137,42,.06);border:1px solid rgba(184,137,42,.2);border-radius:10px;padding:12px 14px;font-size:13px;color:var(--bark);margin-bottom:16px;line-height:1.6;}

/* Toast */
.toast{position:fixed;bottom:28px;right:28px;background:var(--earth);color:var(--rice);padding:14px 20px;border-radius:14px;font-size:13.5px;font-weight:600;z-index:1000;display:flex;align-items:center;gap:10px;box-shadow:0 16px 48px rgba(44,26,14,.3);animation:toastUp .3s var(--ease) both;max-width:320px;border-left:3px solid var(--grain);}
@keyframes toastUp{from{opacity:0;transform:translateY(20px) scale(.97);}to{opacity:1;transform:none;}}

/* Responsive */
@media(max-width:1024px){.page-layout{grid-template-columns:1fr;}.sidebar{position:static;}}
@media(max-width:640px){
  .wrap{padding:0 20px;}
  .main-nav{display:none;}
  .hero-stats{display:none;}
  .page-body{padding:20px 0 72px;}
  .order-item-row{grid-template-columns:44px 1fr auto;}
}
</style>
</head>
<body>

<!-- HEADER -->
<header class="site-header">
  <div class="wrap">
    <div class="header-inner">
      <a href="/index.php" class="logo">
        <div class="logo-mark">
          <svg viewBox="0 0 24 24"><path d="M12 3C9.5 3 7 5.2 7 8.5c0 2.1 1 3.9 2.5 5l2.5 2 2.5-2C16 12.4 17 10.6 17 8.5 17 5.2 14.5 3 12 3Zm0 9c-2 0-3.5-1.6-3.5-3.5S10 5 12 5s3.5 1.6 3.5 3.5S14 12 12 12Zm-4 5h8v1.5c0 1.4-1.8 2.5-4 2.5s-4-1.1-4-2.5V17Z"/></svg>
        </div>
        <div>
          <span class="logo-name">Bigasify</span>
          <span class="logo-tagline">Premium Wholesale Rice</span>
        </div>
      </a>
      <nav class="main-nav">
        <a href="/index.php">Home</a>
        <a href="/shop/products.php">Products</a>
        <a href="/pages/about.php">About</a>
        <a href="/pages/contact.php">Contact</a>
      </nav>
      <div class="nav-actions">
        <a href="/account/profile.php" class="hdr-btn" title="My Account">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </a>
      </div>
    </div>
  </div>
</header>

<!-- PAGE HERO -->
<div class="page-hero">
  <div class="wrap">
    <div class="page-hero-inner">
      <div class="avatar-circle"><?=$initials?></div>
      <div class="hero-text">
        <h1><?=$fullName?></h1>
        <p><?=htmlspecialchars($customer['email'])?> <?=$customer['phone']?'· '.htmlspecialchars($customer['phone']):''?></p>
      </div>
      <div class="hero-stats">
        <div class="hstat">
          <div class="hstat-num"><?=$orderCount?></div>
          <div class="hstat-lbl">Total Orders</div>
        </div>
        <div class="hstat-div"></div>
        <div class="hstat">
          <div class="hstat-num"><?=$addressCount?></div>
          <div class="hstat-lbl">Addresses</div>
        </div>
        <div class="hstat-div"></div>
        <div class="hstat">
          <div class="hstat-num"><?=$returnCount?></div>
          <div class="hstat-lbl">Returns</div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- BREADCRUMB -->
<div class="breadcrumb-bar">
  <div class="wrap">
    <div class="breadcrumb-inner">
      <a href="/index.php">Home</a>
      <span class="breadcrumb-sep">›</span>
      <span class="breadcrumb-cur">My Account</span>
    </div>
  </div>
</div>

<!-- PAGE BODY -->
<div class="page-body">
  <div class="wrap">
    <div class="page-layout">

      <!-- SIDEBAR -->
      <aside class="sidebar">
        <div class="sidebar-section">My Account</div>
        <a href="/account/profile.php" class="sidebar-link active"><i class="fa fa-box-open"></i> Orders</a>
        <a href="/account/order_history.php" class="sidebar-link"><i class="fa fa-history"></i> Order History</a>
        <a href="/account/personal.php" class="sidebar-link"><i class="fa fa-user"></i> Personal Data</a>
        <a href="/account/password.php" class="sidebar-link"><i class="fa fa-lock"></i> Change Password</a>
        <a href="/account/address.php" class="sidebar-link"><i class="fa fa-home"></i> Addresses</a>
        <div class="sidebar-divider"></div>
        <a href="/auth/logout.php" class="sidebar-logout"><i class="fa fa-sign-out-alt"></i> Sign Out</a>
      </aside>

      <!-- MAIN -->
      <main class="main-content">

        <!-- ORDERS CARD -->
        <div class="content-card" id="ordersCard">
          <!-- FILTER TABS -->
          <div class="filter-bar" id="filterBar">
            <button class="filter-tab active" data-status="All">All <span class="cnt"><?=$statusCounts['All']?></span></button>
            <button class="filter-tab" data-status="Pending">Pending <span class="cnt"><?=$statusCounts['Pending']?></span></button>
            <button class="filter-tab" data-status="Processing">Processing <span class="cnt"><?=$statusCounts['Processing']?></span></button>
            <button class="filter-tab" data-status="Shipped">Shipped <span class="cnt"><?=$statusCounts['Shipped']?></span></button>
            <button class="filter-tab" data-status="Delivered">Delivered <span class="cnt"><?=$statusCounts['Delivered']?></span></button>
            <button class="filter-tab" data-status="Cancelled">Cancelled <span class="cnt"><?=$statusCounts['Cancelled']?></span></button>
            <button class="filter-tab" data-status="Returns">Returns <span class="cnt"><?=$statusCounts['Returns']?></span></button>
          </div>

          <!-- ORDER LIST -->
          <div class="orders-wrap" id="ordersWrap">
            <?php if (!empty($orders)): ?>
              <?php foreach ($orders as $order): ?>
              <div class="order-card" data-status="<?=strtolower($order['status'])?>" id="order-row-<?=$order['id']?>">

                <div class="order-card-head">
                  <div>
                    <div class="order-id">Order #<?=htmlspecialchars($order['id'])?></div>
                    <div class="order-date-line"><i class="fa fa-calendar" style="font-size:10px;color:var(--ash)"></i> <?=$order['date']?></div>
                  </div>
                  <span class="order-status-pill status-<?=strtolower($order['status'])?>"><?=$order['status']?></span>
                </div>

                <div class="order-items-list">
                  <?php foreach ($order['items'] as $idx => $item): ?>
                  <div class="order-item-row">
                    <img class="oi-img"
                         src="<?=htmlspecialchars($item['image'])?>"
                         alt="<?=htmlspecialchars($item['name'])?>"
                         onerror="this.onerror=null;this.src='/assets/placeholder.svg'">
                    <div>
                      <div class="oi-name"><?=htmlspecialchars($item['name'])?></div>
                      <div class="oi-meta">Qty: <?=$item['qty']?> sack<?=$item['qty']>1?'s':''?> · ₱<?=number_format($item['price'],2)?>/sack</div>
                      <?php if ($order['status'] === 'Delivered'): ?>
                        <button class="btn-review" data-order-id="<?=$order['id']?>" data-item-index="<?=$idx?>" data-item-name="<?=htmlspecialchars($item['name'])?>"><i class="fa fa-star"></i> Review</button>
                      <?php endif; ?>
                    </div>
                    <div>
                      <div class="oi-price">₱<?=number_format($item['price']*$item['qty'],2)?></div>
                    </div>
                  </div>
                  <?php endforeach; ?>
                </div>

                <div class="order-totals">
                  <div class="tot-row"><span>Subtotal</span><span>₱<?=number_format($order['subtotal'],2)?></span></div>
                  <div class="tot-row"><span>Shipping Fee</span><span>₱<?=number_format($order['shipping'],2)?></span></div>
                  <div class="tot-row grand"><span>Order Total</span><span>₱<?=number_format($order['total'],2)?></span></div>
                </div>

                <div class="order-actions-bar">
                  <?php if ($order['status'] === 'Pending'): ?>
                    <button class="btn-act btn-cancel" data-order-id="<?=$order['id']?>"><i class="fa fa-times-circle"></i> Cancel Order</button>
                  <?php elseif ($order['status'] === 'Processing'): ?>
                    <button class="btn-act btn-contact" data-order-id="<?=$order['id']?>"><i class="fa fa-phone"></i> Contact Support</button>
                  <?php elseif ($order['status'] === 'Shipped'): ?>
                    <button class="btn-act btn-track" data-order-id="<?=$order['id']?>" data-order='<?=htmlspecialchars(json_encode($order),ENT_QUOTES)?>'><i class="fa fa-map-marker-alt"></i> Track Order</button>
                  <?php elseif ($order['status'] === 'Delivered'): ?>
                    <button class="btn-act btn-return" data-order-id="<?=$order['id']?>"><i class="fa fa-undo"></i> Return / Refund</button>
                  <?php elseif ($order['status'] === 'Cancelled'): ?>
                    <button class="btn-act btn-info-dis" disabled><i class="fa fa-ban"></i> Order Cancelled</button>
                  <?php endif; ?>
                  <button class="btn-act btn-receipt" data-order-id="<?=$order['id']?>"><i class="fa fa-receipt"></i> View Receipt</button>
                </div>

              </div>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="empty-state">
                <span class="ei">🛒</span>
                <h4>No orders yet</h4>
                <p>Start shopping to see your wholesale orders here.</p>
              </div>
            <?php endif; ?>

            <!-- filtered empty -->
            <div class="empty-state" id="filteredEmpty" style="display:none;">
              <span class="ei">🔍</span>
              <h4 id="filteredEmptyTitle">No orders found</h4>
              <p id="filteredEmptyBody">Orders matching this filter will appear here.</p>
            </div>
          </div>

          <!-- RETURNS SECTION -->
          <div class="returns-section" id="returnsSection">
            <div class="returns-header">
              <div>
                <h3>Returns & Refunds</h3>
                <p>Track your return and refund requests in real time.</p>
              </div>
              <span style="font-size:1.8rem;opacity:.25">↩</span>
            </div>
            <div class="returns-list" id="returnsTimelineList"></div>
            <div class="empty-state" id="returnsEmpty" style="display:none;padding:32px 20px;">
              <span class="ei">↩</span>
              <h4>No returns yet</h4>
              <p>Your return requests will appear here.</p>
            </div>
          </div>
        </div>

      </main>
    </div>
  </div>
</div>

<!-- ══ RECEIPT MODAL ══ -->
<div class="modal-overlay" id="receiptModal">
  <div class="modal-box">
    <div class="modal-head">
      <div>
        <div class="modal-head-title" id="receiptTitle">Order Receipt</div>
        <div class="modal-head-sub" id="receiptSub"></div>
      </div>
      <button class="modal-close-btn" data-close="receiptModal">✕</button>
    </div>
    <div class="modal-body">
      <div class="receipt-address" id="receiptAddress"></div>
      <table class="receipt-table">
        <thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead>
        <tbody id="receiptItems"></tbody>
        <tfoot><tr><td colspan="3" style="text-align:right;padding-right:12px;font-size:13px;color:var(--ash)">Order Total</td><td id="receiptTotal"></td></tr></tfoot>
      </table>
      <div style="margin-top:16px;text-align:center;">
        <a href="/account/profile.php" class="btn-act btn-receipt" style="display:inline-flex;text-decoration:none;"><i class="fa fa-user"></i> Go to My Profile</a>
      </div>
    </div>
  </div>
</div>

<!-- ══ REVIEW MODAL ══ -->
<div class="modal-overlay" id="reviewModal">
  <div class="modal-box" style="max-width:420px;">
    <div class="modal-head">
      <div><div class="modal-head-title" id="reviewTitle">Leave a Review</div></div>
      <button class="modal-close-btn" data-close="reviewModal">✕</button>
    </div>
    <div class="modal-body">
      <span class="modal-label">Your Rating</span>
      <div class="star-row" id="starRow">
        <span class="star" data-value="1">★</span>
        <span class="star" data-value="2">★</span>
        <span class="star" data-value="3">★</span>
        <span class="star" data-value="4">★</span>
        <span class="star" data-value="5">★</span>
      </div>
      <span class="modal-label">Your Feedback</span>
      <textarea class="modal-textarea" id="reviewText" placeholder="Share your experience with this product…"></textarea>
      <button class="btn-modal-submit" id="submitReview"><i class="fa fa-paper-plane"></i> Submit Review</button>
    </div>
  </div>
</div>

<!-- ══ TRACKING MODAL ══ -->
<div class="modal-overlay" id="trackingModal">
  <div class="modal-box" style="max-width:480px;">
    <div class="modal-head">
      <div><div class="modal-head-title" id="trackingTitle">Track Order</div></div>
      <button class="modal-close-btn" data-close="trackingModal">✕</button>
    </div>
    <div class="modal-body">
      <div class="track-progress-bar"><div class="track-progress-fill" id="trackFill" style="width:0%"></div></div>
      <div class="tracking-steps">
        <div class="track-step" data-s="pending"><div class="track-step-ico"><i class="fa fa-clock"></i></div><div class="track-step-lbl">Pending</div></div>
        <div class="track-step" data-s="processing"><div class="track-step-ico"><i class="fa fa-cog"></i></div><div class="track-step-lbl">Processing</div></div>
        <div class="track-step" data-s="shipped"><div class="track-step-ico"><i class="fa fa-truck"></i></div><div class="track-step-lbl">Shipped</div></div>
        <div class="track-step" data-s="delivered"><div class="track-step-ico"><i class="fa fa-check-circle"></i></div><div class="track-step-lbl">Delivered</div></div>
      </div>
      <div id="map"></div>
      <div class="tracking-info-box">
        <div class="tracking-info-row"><span class="ti-lbl">Order ID</span><span class="ti-val" id="tiOrderId"></span></div>
        <div class="tracking-info-row"><span class="ti-lbl">Status</span><span class="ti-val" id="tiStatus"></span></div>
        <div class="tracking-info-row"><span class="ti-lbl">Address</span><span class="ti-val" id="tiAddress"></span></div>
      </div>
    </div>
  </div>
</div>

<!-- ══ RETURN MODAL ══ -->
<div class="modal-overlay" id="returnModal">
  <div class="modal-box" style="max-width:440px;">
    <div class="modal-head">
      <div><div class="modal-head-title">Request Return / Refund</div><div class="modal-head-sub">Order #<span id="returnOrderDisplay"></span></div></div>
      <button class="modal-close-btn" data-close="returnModal">✕</button>
    </div>
    <div class="modal-body">
      <div class="return-form-note">Please describe the issue clearly so our team can process your request promptly.</div>
      <span class="modal-label">Reason for Return</span>
      <textarea class="modal-textarea" id="returnReason" placeholder="e.g. Item was damaged, wrong variety shipped, quality issue…"></textarea>
      <button class="btn-modal-submit" id="submitReturn"><i class="fa fa-paper-plane"></i> Submit Request</button>
    </div>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>
let orders        = <?=json_encode($orders)?>;
let returnRequests= <?=json_encode($returns)?>;
let statusCounts  = <?=json_encode($statusCounts)?>;
orders        = Array.isArray(orders) ? orders : [];
returnRequests= Array.isArray(returnRequests) ? returnRequests : [];

let currentReturnOrderId=null, currentReviewOrderId=null, currentReviewItemIdx=null, leafletMap=null;

/* ── helpers ── */
function showToast(msg){document.querySelector('.toast')?.remove();const t=document.createElement('div');t.className='toast';t.innerHTML='🌾 '+msg;document.body.appendChild(t);setTimeout(()=>{t.style.transition='opacity .3s';t.style.opacity='0';setTimeout(()=>t.remove(),300);},3500);}
function findOrder(id){return orders.find(o=>o.id==id);}
function computeProgress(s){const m={pending:10,processing:40,shipped:70,delivered:100,cancelled:0};return m[String(s).toLowerCase()]??10;}
function statusClass(s){const m={pending:'status-pending',processing:'status-processing',shipped:'status-shipped',delivered:'status-delivered',cancelled:'status-cancelled'};return m[String(s).toLowerCase()]||'status-processing';}
function escHtml(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));}

/* ── FILTER TABS ── */
const filterTabs   = document.querySelectorAll('.filter-tab');
const orderCards   = document.querySelectorAll('.order-card');
const filteredEmpty= document.getElementById('filteredEmpty');
const returnsSection=document.getElementById('returnsSection');
const ordersWrap   = document.getElementById('ordersWrap');

function filterOrders(status){
  const norm=(status||'all').toLowerCase();
  if(norm==='returns'){
    orderCards.forEach(c=>c.style.display='none');
    if(filteredEmpty)filteredEmpty.style.display='none';
    returnsSection.style.display='block';
    renderReturns();
    return;
  }
  returnsSection.style.display='none';
  let visible=0;
  orderCards.forEach(c=>{
    const cs=(c.dataset.status||'').toLowerCase();
    const show=norm==='all'||cs===norm;
    c.style.display=show?'':'none';
    if(show)visible++;
  });
  if(filteredEmpty){
    if(visible===0){
      document.getElementById('filteredEmptyTitle').textContent=norm==='all'?'No orders yet':'No '+status.toLowerCase()+' orders';
      document.getElementById('filteredEmptyBody').textContent=norm==='all'?'Orders will appear here once you place them.':'You have no orders with this status.';
      filteredEmpty.style.display='flex';
    } else {
      filteredEmpty.style.display='none';
    }
  }
}

filterTabs.forEach(tab=>tab.addEventListener('click',()=>{
  filterTabs.forEach(t=>t.classList.remove('active'));
  tab.classList.add('active');
  filterOrders(tab.dataset.status);
}));

filterOrders('All');

/* ── UPDATE COUNTS ── */
function updateTabCounts(){
  filterTabs.forEach(tab=>{
    const key=tab.dataset.status;
    const cnt=tab.querySelector('.cnt');
    if(cnt&&statusCounts[key]!==undefined)cnt.textContent=statusCounts[key];
  });
}
updateTabCounts();

/* ── RECEIPT MODAL ── */
function openReceipt(orderId){
  const order=findOrder(orderId);
  if(!order)return;
  document.getElementById('receiptTitle').textContent='Order #'+order.id;
  document.getElementById('receiptSub').textContent=order.date+' · '+order.status;
  document.getElementById('receiptAddress').innerHTML='<i class="fa fa-map-marker-alt"></i> '+escHtml(order.shipping_address);
  let rows='',total=0;
  (order.items||[]).forEach(item=>{
    const sub=item.price*item.qty;total+=sub;
    rows+=`<tr><td>${escHtml(item.name)}</td><td>${item.qty}</td><td>₱${parseFloat(item.price).toFixed(2)}</td><td>₱${sub.toFixed(2)}</td></tr>`;
  });
  document.getElementById('receiptItems').innerHTML=rows;
  document.getElementById('receiptTotal').textContent='₱'+total.toFixed(2);
  openModal('receiptModal');
}

/* ── TRACKING MODAL ── */
function openTracking(orderId){
  const order=findOrder(orderId);
  if(!order)return;
  document.getElementById('trackingTitle').textContent='Track Order #'+order.id;
  document.getElementById('tiOrderId').textContent=order.id;
  document.getElementById('tiStatus').textContent=order.status;
  document.getElementById('tiAddress').textContent=order.shipping_address;
  const prog=computeProgress(order.status);
  document.getElementById('trackFill').style.width=prog+'%';
  const statusOrder=['pending','processing','shipped','delivered'];
  const curIdx=statusOrder.indexOf((order.status||'').toLowerCase());
  document.querySelectorAll('.track-step').forEach((step,i)=>{
    step.classList.remove('done','active');
    if(i<curIdx)step.classList.add('done');
    else if(i===curIdx)step.classList.add('active');
  });
  openModal('trackingModal');
  setTimeout(()=>{
    if(leafletMap)leafletMap.remove();
    leafletMap=L.map('map').setView([order.tracking.lat,order.tracking.lng],13);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'© OpenStreetMap'}).addTo(leafletMap);
    L.marker([order.tracking.lat,order.tracking.lng]).addTo(leafletMap).bindPopup('<strong>Order #'+order.id+'</strong><br>'+order.status).openPopup();
  },100);
}

/* ── RETURN MODAL ── */
function openReturn(orderId){
  currentReturnOrderId=orderId;
  document.getElementById('returnOrderDisplay').textContent=orderId;
  document.getElementById('returnReason').value='';
  openModal('returnModal');
}

/* ── REVIEW MODAL ── */
function openReview(orderId,itemIdx,itemName){
  currentReviewOrderId=orderId;
  currentReviewItemIdx=itemIdx;
  document.getElementById('reviewTitle').textContent='Review: '+itemName;
  document.getElementById('reviewText').value='';
  document.querySelectorAll('#starRow .star').forEach(s=>s.classList.remove('filled'));
  openModal('reviewModal');
}

/* ── MODAL HELPERS ── */
function openModal(id){document.getElementById(id).classList.add('open');}
function closeModal(id){document.getElementById(id).classList.remove('open');}

document.querySelectorAll('[data-close]').forEach(btn=>btn.addEventListener('click',()=>closeModal(btn.dataset.close)));
document.querySelectorAll('.modal-overlay').forEach(overlay=>overlay.addEventListener('click',e=>{if(e.target===overlay)closeModal(overlay.id);}));

/* ── GLOBAL CLICK DELEGATION ── */
document.addEventListener('click',e=>{
  const cancel=e.target.closest('.btn-cancel');
  if(cancel){e.preventDefault();handleCancel(cancel.dataset.orderId);return;}

  const contact=e.target.closest('.btn-contact');
  if(contact){e.preventDefault();showToast('Email us at support@bigasify.ph or call +63 900 000 0000.');return;}

  const ret=e.target.closest('.btn-return');
  if(ret){e.preventDefault();openReturn(ret.dataset.orderId);return;}

  const receipt=e.target.closest('.btn-receipt[data-order-id]');
  if(receipt){e.preventDefault();openReceipt(receipt.dataset.orderId);return;}

  const track=e.target.closest('.btn-track');
  if(track){e.preventDefault();openTracking(track.dataset.orderId);return;}

  const review=e.target.closest('.btn-review');
  if(review){e.preventDefault();openReview(review.dataset.orderId,review.dataset.itemIndex,review.dataset.itemName);return;}
});

/* ── CANCEL ORDER ── */
function handleCancel(orderId){
  if(!confirm('Cancel Order #'+orderId+'? This cannot be undone.'))return;
  fetch('/account/order_actions.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'cancel',orderCode:orderId})})
    .then(r=>r.json())
    .then(data=>{
      if(data.success){applyStatus(orderId,'Cancelled');showToast('Order #'+orderId+' cancelled.');}
      else showToast(data.message||'Unable to cancel order.');
    }).catch(()=>showToast('Something went wrong.'));
}

/* ── APPLY STATUS ── */
function applyStatus(orderId,newStatus){
  const order=findOrder(orderId);
  if(!order||order.status===newStatus)return;
  const prev=order.status;
  order.status=newStatus;
  order.status_class=statusClass(newStatus);
  const card=document.getElementById('order-row-'+orderId);
  if(card){
    const pill=card.querySelector('.order-status-pill');
    if(pill){pill.textContent=newStatus;pill.className='order-status-pill '+statusClass(newStatus);}
    const actBar=card.querySelector('.order-actions-bar');
    if(actBar){actBar.innerHTML=renderActions(order);}
    card.dataset.status=(newStatus||'').toLowerCase();
  }
  if(statusCounts[prev]!==undefined)statusCounts[prev]=Math.max(0,(statusCounts[prev]||0)-1);
  if(statusCounts[newStatus]!==undefined)statusCounts[newStatus]=(statusCounts[newStatus]||0)+1;
  else statusCounts[newStatus]=1;
  statusCounts['All']=orders.length;
  updateTabCounts();
  filterOrders(document.querySelector('.filter-tab.active')?.dataset.status||'All');
}

function renderActions(order){
  let h='';
  if(order.status==='Pending') h+=`<button class="btn-act btn-cancel" data-order-id="${order.id}"><i class="fa fa-times-circle"></i> Cancel Order</button>`;
  else if(order.status==='Processing') h+=`<button class="btn-act btn-contact" data-order-id="${order.id}"><i class="fa fa-phone"></i> Contact Support</button>`;
  else if(order.status==='Shipped') h+=`<button class="btn-act btn-track" data-order-id="${order.id}"><i class="fa fa-map-marker-alt"></i> Track Order</button>`;
  else if(order.status==='Delivered') h+=`<button class="btn-act btn-return" data-order-id="${order.id}"><i class="fa fa-undo"></i> Return / Refund</button>`;
  else if(order.status==='Cancelled') h+=`<button class="btn-act btn-info-dis" disabled><i class="fa fa-ban"></i> Order Cancelled</button>`;
  h+=`<button class="btn-act btn-receipt" data-order-id="${order.id}"><i class="fa fa-receipt"></i> View Receipt</button>`;
  return h;
}

/* ── STAR RATING ── */
document.getElementById('starRow').addEventListener('click',e=>{
  if(!e.target.classList.contains('star'))return;
  const val=parseInt(e.target.dataset.value);
  document.querySelectorAll('#starRow .star').forEach(s=>s.classList.toggle('filled',parseInt(s.dataset.value)<=val));
});

document.getElementById('submitReview').addEventListener('click',()=>{
  const rating = document.querySelectorAll('#starRow .star.filled').length;
  const text   = document.getElementById('reviewText').value.trim();
  if (!rating || !text) { showToast('Please add a rating and feedback.'); return; }

  const btn = document.getElementById('submitReview');
  btn.disabled = true;
  btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Submitting…';

  fetch('/shop/handle_review.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      orderCode:  currentReviewOrderId,
      itemIndex:  currentReviewItemIdx,
      rating:     rating,
      comment:    text
    })
  })
  .then(r => r.json())
  .then(data => {
    showToast(data.message || (data.success ? 'Review submitted!' : 'Something went wrong.'));
    if (data.success) {
      // Hide the Review button for this item so it can't be submitted twice
      const card = document.getElementById('order-row-' + currentReviewOrderId);
      if (card) {
        const reviewBtns = card.querySelectorAll('.btn-review');
        if (reviewBtns[currentReviewItemIdx]) {
          reviewBtns[currentReviewItemIdx].style.display = 'none';
        }
      }
      closeModal('reviewModal');
    }
  })
  .catch(() => showToast('Network error. Please try again.'))
  .finally(() => {
    btn.disabled = false;
    btn.innerHTML = '<i class="fa fa-paper-plane"></i> Submit Review';
  });
});

/* ── SUBMIT RETURN ── */
document.getElementById('submitReturn').addEventListener('click',()=>{
  const reason=document.getElementById('returnReason').value.trim();
  if(!reason){showToast('Please provide a reason.');return;}
  if(!confirm('Submit return request for Order #'+currentReturnOrderId+'?'))return;
  fetch('/account/handle_return_request.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'orderId='+encodeURIComponent(currentReturnOrderId)+'&reason='+encodeURIComponent(reason)})
    .then(r=>r.json())
    .then(data=>{
      showToast(data.message||'Request submitted!');
      if(data.success){
        const now=new Date().toISOString().slice(0,19).replace('T',' ');
        const existing=returnRequests.findIndex(r=>String(r.order_id)===String(currentReturnOrderId));
        const entry={order_id:currentReturnOrderId,status:'Requested',reason,request_date:now,response_date:null,updated_at:now};
        if(existing>=0)returnRequests[existing]=entry;else returnRequests.unshift(entry);
        statusCounts['Returns']=returnRequests.length;
        updateTabCounts();
        renderReturns();
        closeModal('returnModal');
      }
    }).catch(()=>showToast('Something went wrong.'));
});

/* ── RENDERS RETURNS ── */
function renderReturns(){
  const list=document.getElementById('returnsTimelineList');
  const empty=document.getElementById('returnsEmpty');
  if(!returnRequests.length){list.innerHTML='';empty.style.display='block';return;}
  empty.style.display='none';
  list.innerHTML=returnRequests.map(ret=>{
    const status=ret.status||'Requested';
    const sc=status.toLowerCase()==='approved'?'return-approved':status.toLowerCase()==='rejected'||status.toLowerCase()==='cancelled'?'return-rejected':status.toLowerCase()==='processing'?'return-processing':'return-requested';
    const updated=ret.updated_at?new Date(ret.updated_at).toLocaleString():'Pending update';
    return `<div class="return-card">
      <div class="return-card-top">
        <span class="return-badge ${sc}">${escHtml(status)}</span>
        <span class="return-date"><i class="fa fa-clock"></i> ${updated}</span>
      </div>
      <div class="return-order-id">Order #${escHtml(ret.order_id)}</div>
      <div class="return-reason">${escHtml(ret.reason||'No reason provided.')}</div>
    </div>`;
  }).join('');
}

/* ── AUTO REFRESH ── */
function refreshFromServer(){
  fetch('/account/order_actions.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'list'})})
    .then(r=>r.json())
    .then(data=>{
      if(data.success){
        if(Array.isArray(data.orders))data.orders.forEach(so=>{const lo=findOrder(so.id);if(lo&&lo.status!==so.status)applyStatus(lo.id,so.status);});
        if(Array.isArray(data.returns)){returnRequests=data.returns;statusCounts['Returns']=returnRequests.length;updateTabCounts();renderReturns();}
      }
    }).catch(()=>{});
}
setInterval(refreshFromServer,30000);
refreshFromServer();
</script>
</body>
</html>