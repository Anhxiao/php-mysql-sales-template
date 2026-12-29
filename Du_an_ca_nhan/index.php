<?php
require_once 'config.php';
require_login();
verify_csrf();
$allowed=['dashboard','categories','products','suppliers','customers','warehouses','receipts','issues','inventory','stocktake','logs'];
$page=$_GET['page'] ?? 'dashboard';
if (!in_array($page,$allowed,true)) $page='dashboard';
$pdo=db();

/* Xử lý biểu mẫu */
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $action=$_POST['action'] ?? '';
    try {
        if ($action==='save_master') {
            $type=$_POST['type'] ?? '';
            $id=(int)($_POST['id'] ?? 0);
            $map=[
                'categories'=>['category_name'],
                'products'=>['category_id','sku','product_name','unit','purchase_price'],
                'suppliers'=>['supplier_name','phone','email','address'],
                'customers'=>['customer_name','phone','email','address'],
                'warehouses'=>['warehouse_name','address','manager_name'],
            ];
            if (!isset($map[$type])) throw new Exception('Dữ liệu không hợp lệ.');
            $fields=$map[$type]; $values=[];
            $primaryKeys=['categories'=>'category_id','products'=>'product_id','suppliers'=>'supplier_id','customers'=>'customer_id','warehouses'=>'warehouse_id'];
            foreach($fields as $f) $values[] = trim((string)($_POST[$f] ?? ''));
            if (in_array($type,['categories','products','suppliers','customers','warehouses'],true) && $values[0]==='') throw new Exception('Vui lòng nhập trường bắt buộc.');
            if ($id>0) {
                $sets=implode(',',array_map(fn($f)=>"$f=?", $fields));
                $values[]=$id;
                $pdo->prepare("UPDATE $type SET $sets WHERE ".$primaryKeys[$type]."=?")->execute($values);
                log_action('Cập nhật',$type.' #'.$id);
            } else {
                $cols=implode(',',$fields); $marks=implode(',',array_fill(0,count($fields),'?'));
                $pdo->prepare("INSERT INTO $type($cols) VALUES($marks)")->execute($values);
                log_action('Thêm mới',$type);
            }
            flash('Đã lưu dữ liệu thành công.'); redirect('index.php?page='.$type);
        }
        if ($action==='delete_master') {
            require_admin();
            $type=$_POST['type']; $id=(int)$_POST['id'];
            $pk=['categories'=>'category_id','products'=>'product_id','suppliers'=>'supplier_id','customers'=>'customer_id','warehouses'=>'warehouse_id'][$type] ?? '';
            if (!$pk) throw new Exception('Loại dữ liệu không hợp lệ.');
            $pdo->prepare("DELETE FROM $type WHERE $pk=?")->execute([$id]);
            log_action('Xóa',$type.' #'.$id); flash('Đã xóa bản ghi.'); redirect('index.php?page='.$type);
        }
        if ($action==='create_document') {
            $kind=$_POST['kind'];
            if (!in_array($kind,['IN','OUT'],true)) throw new Exception('Loại phiếu không hợp lệ.');
            $warehouse=(int)$_POST['warehouse_id'];
            $partner=(int)($_POST['partner_id'] ?? 0);
            $items=$_POST['items'] ?? [];
            if (!$items) throw new Exception('Phiếu phải có ít nhất một sản phẩm.');
            $pdo->beginTransaction();
            $code=($kind==='IN'?'PN':'PX').date('YmdHis');
            if ($kind==='IN') {
                $pdo->prepare('INSERT INTO receipts(receipt_code,supplier_id,warehouse_id,user_id,note) VALUES(?,?,?,?,?)')->execute([$code,$partner,$warehouse,current_user()['user_id'],trim($_POST['note']??'')]);
                $docId=(int)$pdo->lastInsertId();
            } else {
                $pdo->prepare('INSERT INTO issues(issue_code,customer_id,warehouse_id,user_id,note) VALUES(?,?,?,?,?)')->execute([$code,$partner?:null,$warehouse,current_user()['user_id'],trim($_POST['note']??'')]);
                $docId=(int)$pdo->lastInsertId();
            }
            foreach($items as $item) {
                $pid=(int)($item['product_id']??0); $qty=(int)($item['quantity']??0); $price=(float)($item['price']??0);
                if ($pid<=0 || $qty<=0 || $price<0) throw new Exception('Thông tin sản phẩm trong phiếu không hợp lệ.');
                $st=$pdo->prepare('SELECT quantity_in_stock FROM inventory WHERE product_id=? AND warehouse_id=? FOR UPDATE');
                $st->execute([$pid,$warehouse]); $inv=$st->fetch(); $current=(int)($inv['quantity_in_stock']??0);
                if ($kind==='OUT' && $current<$qty) throw new Exception('Không đủ tồn kho cho sản phẩm ID '.$pid.'. Hiện có: '.$current);
                if ($kind==='IN') {
                    $pdo->prepare('INSERT INTO receipt_details(receipt_id,product_id,quantity,unit_price) VALUES(?,?,?,?)')->execute([$docId,$pid,$qty,$price]);
                    $pdo->prepare('INSERT INTO inventory(product_id,warehouse_id,quantity_in_stock) VALUES(?,?,?) ON DUPLICATE KEY UPDATE quantity_in_stock=quantity_in_stock+VALUES(quantity_in_stock)')->execute([$pid,$warehouse,$qty]);
                } else {
                    $pdo->prepare('INSERT INTO issue_details(issue_id,product_id,quantity,unit_price) VALUES(?,?,?,?)')->execute([$docId,$pid,$qty,$price]);
                    $pdo->prepare('INSERT INTO inventory(product_id,warehouse_id,quantity_in_stock) VALUES(?,?,0) ON DUPLICATE KEY UPDATE quantity_in_stock=quantity_in_stock-'.(int)$qty)->execute([$pid,$warehouse]);
                }
            }
            $pdo->commit();
            log_action($kind==='IN'?'Lập phiếu nhập':'Lập phiếu xuất',$code);
            flash('Tạo phiếu '.$code.' thành công; tồn kho đã được cập nhật.');
            redirect('index.php?page='.($kind==='IN'?'receipts':'issues'));
        }
        if ($action==='stocktake') {
            $pid=(int)$_POST['product_id']; $wid=(int)$_POST['warehouse_id']; $actual=(int)$_POST['actual_quantity'];
            if ($actual<0) throw new Exception('Số lượng thực tế không hợp lệ.');
            $pdo->beginTransaction();
            $s=$pdo->prepare('SELECT quantity_in_stock FROM inventory WHERE product_id=? AND warehouse_id=? FOR UPDATE');
            $s->execute([$pid,$wid]); $row=$s->fetch();
            $system=(int)($row['quantity_in_stock']??0); $diff=$actual-$system;
            $pdo->prepare('INSERT INTO inventory(product_id,warehouse_id,quantity_in_stock) VALUES(?,?,?) ON DUPLICATE KEY UPDATE quantity_in_stock=VALUES(quantity_in_stock)')->execute([$pid,$wid,$actual]);
            $pdo->prepare('INSERT INTO stocktakes(product_id,warehouse_id,user_id,system_quantity,actual_quantity,difference_quantity,note) VALUES(?,?,?,?,?,?,?)')->execute([$pid,$wid,current_user()['user_id'],$system,$actual,$diff,trim($_POST['note']??'')]);
            $pdo->commit(); log_action('Kiểm kê','Sản phẩm #'.$pid.', chênh lệch '.$diff);
            flash('Đã lưu kết quả kiểm kê và cập nhật tồn kho.'); redirect('index.php?page=stocktake');
        }
    } catch(Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('Không thể thực hiện: '.$ex->getMessage(),'danger');
        redirect('index.php?page='.$page);
    }
}

/* Dữ liệu hiển thị */
$flash=$_SESSION['flash']??null; unset($_SESSION['flash']);
$counts=[
'products'=>(int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn(),
'categories'=>(int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
'warehouses'=>(int)$pdo->query('SELECT COUNT(*) FROM warehouses')->fetchColumn(),
'receipts'=>(int)$pdo->query('SELECT COUNT(*) FROM receipts')->fetchColumn(),
'issues'=>(int)$pdo->query('SELECT COUNT(*) FROM issues')->fetchColumn(),
'stock'=>(int)$pdo->query('SELECT COALESCE(SUM(quantity_in_stock),0) FROM inventory')->fetchColumn()
];
$search=trim($_GET['q']??'');
$tables=[
'categories'=>['sql'=>'SELECT * FROM categories ORDER BY category_id DESC','headers'=>['category_id'=>'ID','category_name'=>'Tên danh mục']],
'products'=>['sql'=>'SELECT p.*,c.category_name FROM products p LEFT JOIN categories c ON p.category_id=c.category_id ORDER BY p.product_id DESC','headers'=>['sku'=>'Mã SKU','product_name'=>'Tên sản phẩm','category_name'=>'Danh mục','unit'=>'Đơn vị','purchase_price'=>'Giá tham khảo']],
'suppliers'=>['sql'=>'SELECT * FROM suppliers ORDER BY supplier_id DESC','headers'=>['supplier_name'=>'Nhà cung cấp','phone'=>'Điện thoại','email'=>'Email','address'=>'Địa chỉ']],
'customers'=>['sql'=>'SELECT * FROM customers ORDER BY customer_id DESC','headers'=>['customer_name'=>'Khách hàng','phone'=>'Điện thoại','email'=>'Email','address'=>'Địa chỉ']],
'warehouses'=>['sql'=>'SELECT * FROM warehouses ORDER BY warehouse_id DESC','headers'=>['warehouse_name'=>'Tên kho','address'=>'Địa chỉ','manager_name'=>'Người quản lý']],
];
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e(page_title($page))?> - Quản lý kho</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="assets/style.css" rel="stylesheet"></head><body>
<div class="app-shell"><aside class="sidebar"><div class="sidebar-brand"><span class="brand-icon">WH</span><div><b>WAREHOUSE</b><small>Quản lý kho hàng</small></div></div><div class="nav-label">MENU CHÍNH</div>
<?php foreach(['dashboard','categories','products','suppliers','customers','warehouses','receipts','issues','inventory','stocktake','logs'] as $k): ?><a class="nav-link-custom <?=$page===$k?'active':''?>" href="index.php?page=<?=$k?>"><span><?=['dashboard'=>'▦','categories'=>'▤','products'=>'▣','suppliers'=>'♙','customers'=>'♧','warehouses'=>'▥','receipts'=>'↓','issues'=>'↑','inventory'=>'▦','stocktake'=>'✓','logs'=>'☷'][$k]?></span><?=e(page_title($k))?></a><?php endforeach; ?>
<div class="sidebar-bottom"><div class="user-mini"><div class="avatar"><?=e(mb_substr(current_user()['full_name'],0,1))?></div><div><b><?=e(current_user()['full_name'])?></b><small><?=e(current_user()['role'])?></small></div></div><a href="logout.php" class="btn btn-outline-light btn-sm w-100 mt-3">Đăng xuất</a></div></aside>
<main class="main-area"><header class="topbar"><div><h5><?=e(page_title($page))?></h5><small>Hệ thống quản lý kho hàng · Khoa Công nghệ Thông tin</small></div><div class="text-end"><b><?=e(current_user()['full_name'])?></b><div class="small text-secondary"><?=date('d/m/Y')?></div></div></header><section class="content-area">
<?php if($flash): ?><div class="alert alert-<?=e($flash['type'])?> alert-dismissible fade show"><?=e($flash['message'])?><button class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

<?php if($page==='dashboard'): ?>
<div class="welcome-panel mb-4"><div><h3>Xin chào, <?=e(current_user()['full_name'])?>!</h3><p class="mb-0">Theo dõi tình hình hoạt động kho hàng tại đây.</p></div><div class="welcome-symbol">▦</div></div>
<div class="row g-3 mb-4"><?php foreach([['Sản phẩm',$counts['products'],'▣'],['Danh mục',$counts['categories'],'▤'],['Kho hàng',$counts['warehouses'],'▥'],['Tổng tồn kho',$counts['stock'],'▦'],['Phiếu nhập',$counts['receipts'],'↓'],['Phiếu xuất',$counts['issues'],'↑']] as $c): ?><div class="col-6 col-xl-4"><div class="stat-card"><div class="stat-icon"><?=$c[2]?></div><div class="stat-label"><?=$c[0]?></div><div class="stat-number"><?=number_format($c[1])?></div></div></div><?php endforeach; ?></div>
<div class="card border-0 shadow-sm"><div class="card-body"><h6 class="fw-bold mb-3">Thao tác nhanh</h6><div class="d-flex flex-wrap gap-2"><a class="btn btn-primary" href="index.php?page=products">Quản lý sản phẩm</a><a class="btn btn-success" href="index.php?page=receipts">Lập phiếu nhập</a><a class="btn btn-warning" href="index.php?page=issues">Lập phiếu xuất</a><a class="btn btn-outline-primary" href="index.php?page=inventory">Xem tồn kho</a></div></div></div>

<?php elseif(isset($tables[$page])): $cfg=$tables[$page]; $rows=$pdo->query($cfg['sql'])->fetchAll(); ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><div><h4 class="section-title"><?=e(page_title($page))?></h4><small class="text-secondary">Quản lý và cập nhật dữ liệu <?=strtolower(page_title($page))?>.</small></div><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#editModal" onclick="newRecord()">+ Thêm mới</button></div>
<div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><?php foreach($cfg['headers'] as $h): ?><th><?=$h?></th><?php endforeach; ?><th class="text-end">Thao tác</th></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr><?php foreach($cfg['headers'] as $f=>$h): ?><td><?=e(in_array($f,['purchase_price'])?money($r[$f]):$r[$f])?></td><?php endforeach; ?><td class="text-end"><button class="btn btn-sm btn-outline-primary" onclick='editRecord(<?=json_encode($r,JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)?>)'>Sửa</button> <?php if(is_admin()): ?><form method="post" class="d-inline" onsubmit="return confirm('Bạn chắc chắn muốn xóa?')"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete_master"><input type="hidden" name="type" value="<?=$page?>"><input type="hidden" name="id" value="<?=$r[array_key_first($r)]?>"><button class="btn btn-sm btn-outline-danger">Xóa</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if(!$rows): ?><tr><td colspan="<?=count($cfg['headers'])+1?>" class="text-center text-secondary py-4">Chưa có dữ liệu.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="modal fade" id="editModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content"><div class="modal-header"><h5 class="modal-title">Thông tin <?=e(page_title($page))?></h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_master"><input type="hidden" name="type" value="<?=$page?>"><input type="hidden" name="id" id="record_id" value="0">
<?php if($page==='categories'): ?><label class="form-label">Tên danh mục</label><input class="form-control" name="category_name" id="category_name" required>
<?php elseif($page==='products'): ?><label class="form-label">Danh mục</label><select class="form-select mb-2" name="category_id" id="category_id" required><?php foreach($pdo->query('SELECT * FROM categories ORDER BY category_name') as $c): ?><option value="<?=$c['category_id']?>"><?=e($c['category_name'])?></option><?php endforeach; ?></select><label class="form-label">Mã SKU</label><input class="form-control mb-2" name="sku" id="sku" required><label class="form-label">Tên sản phẩm</label><input class="form-control mb-2" name="product_name" id="product_name" required><label class="form-label">Đơn vị</label><input class="form-control mb-2" name="unit" id="unit" value="Cái" required><label class="form-label">Giá tham khảo</label><input class="form-control" type="number" min="0" name="purchase_price" id="purchase_price" value="0">
<?php else: $prefix=['suppliers'=>'supplier','customers'=>'customer','warehouses'=>'warehouse'][$page]; $name=['suppliers'=>'Nhà cung cấp','customers'=>'Khách hàng','warehouses'=>'Tên kho'][$page]; ?><label class="form-label"><?=$name?></label><input class="form-control mb-2" name="<?=$prefix?>_name" id="<?=$prefix?>_name" required><?php if($page!=='warehouses'): ?><label class="form-label">Điện thoại</label><input class="form-control mb-2" name="phone" id="phone"><label class="form-label">Email</label><input class="form-control mb-2" name="email" id="email"><?php endif; ?><label class="form-label">Địa chỉ</label><input class="form-control mb-2" name="address" id="address"><?php if($page==='warehouses'): ?><label class="form-label">Người quản lý</label><input class="form-control" name="manager_name" id="manager_name"><?php endif; ?><?php endif; ?>
</div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Đóng</button><button class="btn btn-primary">Lưu dữ liệu</button></div></form></div></div>

<?php elseif($page==='inventory'): $rows=$pdo->query('SELECT p.sku,p.product_name,p.unit,w.warehouse_name,i.quantity_in_stock FROM inventory i JOIN products p ON p.product_id=i.product_id JOIN warehouses w ON w.warehouse_id=i.warehouse_id ORDER BY w.warehouse_name,p.product_name')->fetchAll(); ?>
<h4 class="section-title mb-3">Tồn kho theo sản phẩm và kho</h4><div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>Mã SKU</th><th>Sản phẩm</th><th>Kho</th><th>Đơn vị</th><th class="text-end">Số lượng tồn</th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?=e($r['sku'])?></td><td><?=e($r['product_name'])?></td><td><?=e($r['warehouse_name'])?></td><td><?=e($r['unit'])?></td><td class="text-end fw-bold"><?=number_format($r['quantity_in_stock'])?></td></tr><?php endforeach; ?><?php if(!$rows): ?><tr><td colspan="5" class="text-center py-4 text-secondary">Chưa có dữ liệu tồn kho. Hãy lập phiếu nhập trước.</td></tr><?php endif; ?></tbody></table></div></div>

<?php elseif($page==='receipts' || $page==='issues'): $in=$page==='receipts'; $docs=$pdo->query($in?'SELECT r.receipt_code AS code,r.created_at,w.warehouse_name,s.supplier_name AS partner,u.full_name FROM receipts r JOIN warehouses w ON w.warehouse_id=r.warehouse_id LEFT JOIN suppliers s ON s.supplier_id=r.supplier_id JOIN users u ON u.user_id=r.user_id ORDER BY r.receipt_id DESC':'SELECT i.issue_code AS code,i.created_at,w.warehouse_name,c.customer_name AS partner,u.full_name FROM issues i JOIN warehouses w ON w.warehouse_id=i.warehouse_id LEFT JOIN customers c ON c.customer_id=i.customer_id JOIN users u ON u.user_id=i.user_id ORDER BY i.issue_id DESC')->fetchAll(); ?>
<div class="d-flex justify-content-between align-items-center mb-3"><div><h4 class="section-title"><?=e(page_title($page))?></h4><small class="text-secondary">Mỗi phiếu có thể gồm nhiều sản phẩm.</small></div><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#docModal">+ Lập phiếu <?= $in?'nhập':'xuất' ?></button></div>
<div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>Mã phiếu</th><th>Ngày tạo</th><th>Kho</th><th><?= $in?'Nhà cung cấp':'Khách hàng' ?></th><th>Người lập</th></tr></thead><tbody><?php foreach($docs as $d): ?><tr><td class="fw-semibold"><?=e($d['code'])?></td><td><?=e($d['created_at'])?></td><td><?=e($d['warehouse_name'])?></td><td><?=e($d['partner']??'—')?></td><td><?=e($d['full_name'])?></td></tr><?php endforeach; ?><?php if(!$docs): ?><tr><td colspan="5" class="text-center py-4 text-secondary">Chưa có phiếu nào.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="modal fade" id="docModal"><div class="modal-dialog modal-lg"><form method="post" class="modal-content"><div class="modal-header"><h5>Lập phiếu <?= $in?'nhập':'xuất' ?> kho</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="create_document"><input type="hidden" name="kind" value="<?=$in?'IN':'OUT'?>"><div class="row g-2 mb-3"><div class="col-md-6"><label class="form-label">Kho</label><select class="form-select" name="warehouse_id" required><?php foreach($pdo->query('SELECT * FROM warehouses') as $w): ?><option value="<?=$w['warehouse_id']?>"><?=e($w['warehouse_name'])?></option><?php endforeach; ?></select></div><div class="col-md-6"><label class="form-label"><?=$in?'Nhà cung cấp':'Khách hàng'?></label><select class="form-select" name="partner_id"><option value="0">Không chọn</option><?php foreach($pdo->query($in?'SELECT supplier_id AS id,supplier_name AS name FROM suppliers':'SELECT customer_id AS id,customer_name AS name FROM customers') as $p): ?><option value="<?=$p['id']?>"><?=e($p['name'])?></option><?php endforeach; ?></select></div></div><label class="form-label">Danh sách sản phẩm</label><div id="doc-items"><div class="row g-2 mb-2 doc-row"><div class="col-md-5"><select class="form-select" name="items[0][product_id]" required><?php foreach($pdo->query('SELECT product_id,sku,product_name FROM products') as $p): ?><option value="<?=$p['product_id']?>"><?=e($p['sku'].' - '.$p['product_name'])?></option><?php endforeach; ?></select></div><div class="col-md-3"><input class="form-control" type="number" min="1" name="items[0][quantity]" placeholder="Số lượng" required></div><div class="col-md-3"><input class="form-control" type="number" min="0" step="0.01" name="items[0][price]" placeholder="Đơn giá" value="0" required></div><div class="col-md-1"><button type="button" class="btn btn-outline-danger" onclick="this.closest('.doc-row').remove()">×</button></div></div></div><button type="button" class="btn btn-sm btn-outline-primary" onclick="addDocRow()">+ Thêm dòng</button><div class="mt-3"><label class="form-label">Ghi chú</label><input class="form-control" name="note"></div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Lưu và cập nhật tồn kho</button></div></form></div></div>

<?php elseif($page==='stocktake'): $rows=$pdo->query('SELECT st.*,p.product_name,w.warehouse_name,u.full_name FROM stocktakes st JOIN products p ON p.product_id=st.product_id JOIN warehouses w ON w.warehouse_id=st.warehouse_id JOIN users u ON u.user_id=st.user_id ORDER BY st.stocktake_id DESC')->fetchAll(); ?>
<div class="d-flex justify-content-between align-items-center mb-3"><h4 class="section-title">Kiểm kê hàng hóa</h4><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#stockModal">+ Tạo kiểm kê</button></div><div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Thời gian</th><th>Sản phẩm</th><th>Kho</th><th>SL hệ thống</th><th>SL thực tế</th><th>Chênh lệch</th><th>Người kiểm kê</th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?=e($r['created_at'])?></td><td><?=e($r['product_name'])?></td><td><?=e($r['warehouse_name'])?></td><td><?=number_format($r['system_quantity'])?></td><td><?=number_format($r['actual_quantity'])?></td><td class="<?=$r['difference_quantity']<0?'text-danger':'text-success'?> fw-bold"><?=($r['difference_quantity']>0?'+':'').$r['difference_quantity']?></td><td><?=e($r['full_name'])?></td></tr><?php endforeach; ?><?php if(!$rows): ?><tr><td colspan="7" class="text-center py-4 text-secondary">Chưa có dữ liệu kiểm kê.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="modal fade" id="stockModal"><div class="modal-dialog"><form method="post" class="modal-content"><div class="modal-header"><h5>Tạo phiếu kiểm kê</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="stocktake"><label class="form-label">Sản phẩm</label><select class="form-select mb-2" name="product_id"><?php foreach($pdo->query('SELECT * FROM products') as $p): ?><option value="<?=$p['product_id']?>"><?=e($p['sku'].' - '.$p['product_name'])?></option><?php endforeach; ?></select><label class="form-label">Kho</label><select class="form-select mb-2" name="warehouse_id"><?php foreach($pdo->query('SELECT * FROM warehouses') as $w): ?><option value="<?=$w['warehouse_id']?>"><?=e($w['warehouse_name'])?></option><?php endforeach; ?></select><label class="form-label">Số lượng thực tế</label><input class="form-control mb-2" type="number" min="0" name="actual_quantity" required><label class="form-label">Ghi chú</label><input class="form-control" name="note"></div><div class="modal-footer"><button class="btn btn-primary">Lưu kiểm kê</button></div></form></div></div>

<?php elseif($page==='logs'): $rows=$pdo->query('SELECT l.*,u.full_name FROM activity_logs l JOIN users u ON u.user_id=l.user_id ORDER BY l.log_id DESC LIMIT 200')->fetchAll(); ?>
<h4 class="section-title mb-3">Nhật ký hoạt động</h4><div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Thời gian</th><th>Người dùng</th><th>Thao tác</th><th>Chi tiết</th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?=e($r['created_at'])?></td><td><?=e($r['full_name'])?></td><td><?=e($r['action'])?></td><td><?=e($r['detail'])?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>
</section><footer class="footer-note">Website quản lý kho hàng · PHP thuần & MySQL</footer></main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script>
const pageName=<?=json_encode($page)?>;
function newRecord(){document.getElementById('record_id').value=0;document.querySelectorAll('#editModal input:not([type=hidden])').forEach(x=>x.value='');}
function editRecord(row){newRecord();document.getElementById('record_id').value=row[Object.keys(row)[0]];for(const [k,v] of Object.entries(row)){const el=document.getElementById(k);if(el)el.value=v??'';}new bootstrap.Modal(document.getElementById('editModal')).show();}
let rowIndex=1;
function addDocRow(){const first=document.querySelector('.doc-row');if(!first)return;const clone=first.cloneNode(true);clone.querySelectorAll('input,select').forEach(el=>{el.name=el.name.replace(/\[\d+\]/,'['+rowIndex+']');if(el.tagName==='INPUT')el.value=el.type==='number'&&el.name.includes('[price]')?'0':'';});document.getElementById('doc-items').appendChild(clone);rowIndex++;}
</script></body></html>
