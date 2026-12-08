<?php
require __DIR__ . '/includes/functions.php';
require_client();
page_start('Order Catalog', 'catalog.php');
$types = ['souvenir', 'tarpaulin', 'invitation']; $t = $_GET['type'] ?? '';
$sql = 'SELECT catalog_id, item_type, name, description, base_price, min_quantity, lead_time_days, image_path FROM order_catalog WHERE is_available = 1';
$p = [];
if (in_array($t, $types, true)) { $sql .= ' AND item_type = ?'; $p[] = $t; }
$st = db()->prepare($sql . ' ORDER BY item_type, name'); $st->execute($p); $items = $st->fetchAll();
?>
<p class="sub">Made-to-order items for your event. Pick up at the shop once ready.</p>
<div class="tabs"><a href="catalog.php" class="<?= $t === '' ? 'on' : '' ?>">All</a>
<?php foreach ($types as $x): ?><a class="<?= $t === $x ? 'on' : '' ?>" href="?type=<?= $x ?>"><?= e(ucfirst($x)) ?>s</a><?php endforeach; ?></div>
<?php if (!$items): ?><div class="card empty">No catalog items available right now.</div><?php else: ?>
<div class="grid g3"><?php foreach ($items as $i): ?>
  <div class="card"><div class="pimg"><?php if ($i['image_path']): ?><img src="<?= e(img_url($i['image_path'])) ?>" alt="<?= e($i['name']) ?>"><?php else: ?><?= ['souvenir' => '🎁', 'tarpaulin' => '🖼️', 'invitation' => '💌'][$i['item_type']] ?><?php endif; ?></div>
    <span class="badge info"><?= e(ucfirst($i['item_type'])) ?></span>
    <h3 style="margin-top:8px"><?= e($i['name']) ?></h3>
    <p class="mut" style="margin:0 0 8px"><?= e(strlen((string)$i['description']) > 90 ? substr((string)$i['description'], 0, 90) . '...' : (string)$i['description']) ?></p>
    <div class="price">From <?= peso($i['base_price']) ?></div>
    <p class="hint">Minimum <?= (int)$i['min_quantity'] ?> · Ready in <?= (int)$i['lead_time_days'] ?> day(s)</p>
    <a class="btn sm" href="order_new.php?catalog_id=<?= (int)$i['catalog_id'] ?>">Order this</a></div>
<?php endforeach; ?></div><?php endif; ?>
<?php page_end();
