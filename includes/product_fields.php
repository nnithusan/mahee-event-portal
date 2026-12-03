<?php
/**
 * Shared form fields for vendor add / edit product.
 * Expects: $old (array), $item_options, $venue_leaves, $old_venues (int[]), $show_status (bool)
 */
?>
<div class="mb-3">
    <label class="form-label">Product Name <span class="text-danger">*</span></label>
    <input type="text" name="name" class="form-control"
           value="<?= e($old['name']) ?>" placeholder="e.g. Gold Frame Photo Booth" required>
</div>

<div class="mb-3">
    <label class="form-label">What are you offering? <span class="text-danger">*</span></label>
    <select name="item_type_id" id="itemSelect" class="form-select" required>
        <option value="">-- Choose an item --</option>
        <?php foreach ($item_options as $opt): ?>
            <option value="<?= (int)$opt['id'] ?>" data-decor="<?= (int)$opt['in_decor'] ?>"
                <?= (string)$old['item_type_id'] === (string)$opt['id'] ? 'selected' : '' ?>>
                <?= e(($opt['icon'] ? $opt['icon'] . '  ' : '') . $opt['label']) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <div class="form-text">Every product also appears automatically in the <b>Properties</b> list.</div>
</div>

<div class="mb-3 d-none" id="venueWrap">
    <label class="form-label d-block">Where can customers book this? <span class="text-danger">*</span></label>
    <div class="row g-2">
        <?php foreach ($venue_leaves as $v): ?>
            <div class="col-sm-4">
                <input type="checkbox" class="btn-check venue-check" name="venue_ids[]" id="venue<?= (int)$v['id'] ?>"
                       value="<?= (int)$v['id'] ?>" autocomplete="off"
                       <?= in_array((int)$v['id'], $old_venues, true) ? 'checked' : '' ?>>
                <label class="btn btn-outline-secondary w-100 py-2" for="venue<?= (int)$v['id'] ?>">
                    <?= e($v['name']) ?>
                    <?php if ($v['parent_name']): ?><div class="small opacity-75"><?= e($v['parent_name']) ?></div><?php endif; ?>
                </label>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="form-text">Tick every place this item suits. You can change it any time.</div>
</div>

<div class="mb-3">
    <label class="form-label">Price (optional)</label>
    <div class="input-group">
        <span class="input-group-text">$</span>
        <input type="text" name="price" class="form-control" value="<?= e($old['price']) ?>" placeholder="0.00">
    </div>
</div>

<div class="mb-3">
    <label class="form-label">Description (optional)</label>
    <textarea name="description" class="form-control" rows="3"><?= e($old['description']) ?></textarea>
</div>

<div class="mb-4">
    <label class="form-label d-block">Will you deliver this item? <span class="text-danger">*</span></label>
    <div class="btn-group w-100" role="group">
        <input type="radio" class="btn-check" name="delivery_available" id="deliveryYes"
               value="yes" autocomplete="off" <?= $old['delivery_available'] === 'yes' ? 'checked' : '' ?>>
        <label class="btn btn-outline-success" for="deliveryYes">🚚 Yes, I deliver</label>
        <input type="radio" class="btn-check" name="delivery_available" id="deliveryNo"
               value="no" autocomplete="off" <?= $old['delivery_available'] !== 'yes' ? 'checked' : '' ?>>
        <label class="btn btn-outline-secondary" for="deliveryNo">🏬 Pickup only</label>
    </div>
    <div class="form-text">Customers will see this so they know what to expect.</div>
</div>

<?php if (!empty($show_status)): ?>
<div class="mb-4">
    <label class="form-label d-block">Visibility</label>
    <div class="btn-group w-100" role="group">
        <input type="radio" class="btn-check" name="status" id="stActive" value="active" autocomplete="off" <?= $old['status'] === 'active' ? 'checked' : '' ?>>
        <label class="btn btn-outline-success" for="stActive">✅ Active (visible to customers)</label>
        <input type="radio" class="btn-check" name="status" id="stInactive" value="inactive" autocomplete="off" <?= $old['status'] === 'inactive' ? 'checked' : '' ?>>
        <label class="btn btn-outline-secondary" for="stInactive">⏸ Hidden</label>
    </div>
</div>
<?php endif; ?>

<script>
// Venue ticks are only needed for Decor items (not for Tents etc.)
(function () {
    var sel = document.getElementById('itemSelect');
    var wrap = document.getElementById('venueWrap');
    function refresh() {
        var opt = sel.options[sel.selectedIndex];
        var isDecor = opt && opt.dataset.decor === '1';
        wrap.classList.toggle('d-none', !isDecor);
    }
    sel.addEventListener('change', refresh);
    refresh();
})();
</script>
