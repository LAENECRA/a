<?php
require __DIR__ . '/includes/functions.php';
require_client();
page_start('Browse Items', 'products.php');
$q = trim($_GET['q'] ?? ''); $cat = (int)($_GET['category'] ?? 0);
$sql = "SELECT v.variant_id, v.color, v.size, v.specification, v.stock_quantity, v.reserved_quantity, v.low_stock_threshold,
               COALESCE(NULLIF(v.image_path,''), p.image_path) img, COALESCE(v.selling_price, p.selling_price) price,
               p.name, p.unit, p.is_reservable, c.name cat
        FROM product_variants v JOIN products p ON p.product_id = v.product_id JOIN categories c ON c.category_id = p.category_id
        WHERE v.is_active = 1 AND p.is_active = 1";
$params = [];
if ($q !== '') { $sql .= ' AND (p.name LIKE ? OR p.sku LIKE ? OR v.color LIKE ? OR v.size LIKE ? OR v.specification LIKE ?)'; $params = array_fill(0, 5, "%$q%"); }
if ($cat) { $sql .= ' AND p.category_id = ?'; $params[] = $cat; }
$sql .= ' ORDER BY p.name, v.color, v.size LIMIT 120';
$st = db()->prepare($sql); $st->execute($params); $items = $st->fetchAll();
$cats = db()->query('SELECT category_id, name FROM categories ORDER BY name')->fetchAll();
?>
<p class="sub">Ready-made items in the shop. "Available" is the stock on hand minus items already reserved.</p>
<div class="tabs"><a href="products.php<?= $q !== '' ? '?q=' . urlencode($q) : '' ?>" class="<?= $cat ? '' : 'on' ?>">All</a>
<?php foreach ($cats as $c): ?><a class="<?= $cat === (int)$c['category_id'] ? 'on' : '' ?>" href="products.php?category=<?= (int)$c['category_id'] ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>"><?= e($c['name']) ?></a><?php endforeach; ?></div>
<?php if (!$items): ?><div class="card empty">No items found.</div><?php else: ?>
<div class="grid g3">
<?php foreach ($items as $v): $avail = max(0, (int)$v['stock_quantity'] - (int)$v['reserved_quantity']); ?>
  <div class="card">
    <div class="pimg"><?php if ($v['img']): ?><img src="<?= e(img_url($v['img'])) ?>" alt="<?= e($v['name']) ?>"><?php else: ?>🎁<?php endif; ?></div>
    <b><?= e($v['name']) ?></b>
    <div class="mut"><?= e(variant_label($v) ?: $v['cat']) ?></div>
    <div class="price mt" style="margin-top:8px"><?= peso($v['price']) ?> <small class="mut">/ <?= e($v['unit']) ?></small></div>
    <div style="margin:8px 0">
      <?php if ($avail <= 0): ?><span class="badge bad">Out of stock</span>
      <?php elseif ($avail <= (int)$v['low_stock_threshold']): ?><span class="badge warn">Only <?= $avail ?> left</span>
      <?php else: ?><span class="badge ok"><?= $avail ?> available</span><?php endif; ?>
    </div>
    <?php if ($v['is_reservable'] && $avail > 0): ?><a class="btn sm" href="reserve.php?variant_id=<?= (int)$v['variant_id'] ?>">Reserve</a>
    <?php elseif (!$v['is_reservable']): ?><small class="mut">Walk-in purchase only</small>
    <?php else: ?><button class="btn sm" disabled>Reserve</button><?php endif; ?>
  </div>
<?php endforeach; ?></div><?php endif; ?>
<?php page_end();
