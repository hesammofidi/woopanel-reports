<?php defined('ABSPATH') || exit; ?>
<?php use WooPanelInvoices\Text; ?>
<header class="page-hero">
    <div><h1><?= $e($title) ?></h1><p><?= $seller ? 'سفارش‌هایی که ثبت کرده‌اید در این فهرست نمایش داده می‌شوند.' : 'سفارش‌ها را بررسی کنید و فاکتورها را برای چاپ آماده کنید.' ?></p></div>
    <div class="hero-stat"><strong><?= $e($money($total)) ?></strong><span>سفارش در این فهرست</span></div>
</header>
<?php if ($created > 0): ?><p class="alert alert-success" role="status">سفارش شمارهٔ <?= $created ?> ثبت شد.</p><?php endif; ?>
<?php if ($dateError !== ''): ?><p class="alert alert-danger" role="alert"><?= $e($dateError) ?></p><?php endif; ?>
<form class="filter-panel surface order-filters" method="get">
    <input type="hidden" name="action" value="<?= $e(\WooPanelInvoices\Admin::ACTION) ?>">
    <input type="hidden" name="view" value="orders">
    <label class="search-field">جست‌وجو
        <input type="search" name="q" class="form-control" value="<?= $e($search) ?>" placeholder="محصول، شماره سفارش، نام یا موبایل مشتری" maxlength="200">
    </label>
    <label>وضعیت
        <select name="status" class="form-select">
            <option value="">همه وضعیت‌ها</option>
            <?php foreach ($statuses as $key => $label): ?>
                <option value="<?= $e($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= $e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <?php if (!$seller): ?><label>وضعیت چاپ
        <select name="printed" class="form-select">
            <?php foreach (['' => 'همه', 'yes' => 'چاپ شده', 'no' => 'چاپ نشده'] as $key => $label): ?>
                <option value="<?= $e($key) ?>" <?= $printed === $key ? 'selected' : '' ?>><?= $e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label><?php endif; ?>
    <?php if ($channels !== []): ?>
        <?= $this->render('date-field', ['name' => 'from', 'label' => 'از تاریخ و ساعت', 'value' => $from, 'today' => $today, 'optional' => true], false) ?>
        <?= $this->render('date-field', ['name' => 'to', 'label' => 'تا تاریخ و ساعت', 'value' => $to, 'today' => $today, 'optional' => true], false) ?>
        <?php if (!$seller): ?>
            <label>نوع خرید<select class="form-select" name="channel">
                <option value="">همهٔ کانال‌ها</option>
                <?php foreach ($channels as $id => $label): ?>
                    <option value="<?= $e($id) ?>" <?= $channel === $id ? 'selected' : '' ?>><?= $e($label) ?></option>
                <?php endforeach; ?>
            </select></label>
        <?php endif; ?>
    <?php endif; ?>
    <label>تعداد در صفحه
        <select name="size" class="form-select">
            <?php foreach ([20, 50, 100] as $limit): ?>
                <option value="<?= $limit ?>" <?= $size === $limit ? 'selected' : '' ?>><?= $limit ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button class="btn btn-primary">اعمال فیلتر</button>
    <?php if ($status !== '' || $printed !== '' || $search !== '' || $size !== 20 || $channel !== '' || $from !== '' || $to !== ''): ?>
        <a class="btn btn-light" href="<?= $e($url(['view' => 'orders'])) ?>">پاک‌کردن</a>
    <?php endif; ?>
</form>
<section class="surface table-panel" aria-label="فهرست سفارش‌ها">
<?php if (!$seller): ?>
<?php $hasWorkbook = $savedWorkbook !== null; ?>
<dialog class="workbook-export" data-workbook-dialog aria-labelledby="workbook-title">
    <header class="panel-heading">
        <h2 class="panel-title" id="workbook-title">دریافت خروجی سفارش‌ها</h2>
        <button type="button" class="btn btn-sm btn-light" data-workbook-close>بستن</button>
    </header>
    <form method="post" enctype="multipart/form-data" action="<?= $e($url(['view' => 'xlsx'])) ?>"
        data-print-url="<?= $e($url(['view' => 'print'])) ?>" data-workbook>
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="print_range" value="1">
        <div class="output-types">
            <label><input type="checkbox" name="excel" value="1" checked> اکسل</label>
            <label><input type="checkbox" name="print_invoices" value="1"> چاپ فاکتور (PDF)</label>
        </div>
        <div class="output-types" data-print-filter hidden>
            <label><input type="radio" name="print_filter" value="order" checked> از شمارهٔ سفارش</label>
            <label><input type="radio" name="print_filter" value="date"> بازهٔ تاریخ شمسی</label>
        </div>
        <label data-order-start>از سفارش
            <input class="form-control" name="order_from" dir="ltr" inputmode="numeric" maxlength="19" placeholder="شمارهٔ سفارش">
        </label>
        <div class="output-types" data-print-dates hidden>
            <?php foreach (['print_from' => 'از تاریخ', 'print_to' => 'تا تاریخ'] as $name => $label): ?>
                <?php if ($channels !== []): ?>
                    <?= $this->render('date-field', ['name' => $name, 'label' => $label, 'value' => '',
                        'today' => $today, 'optional' => true, 'dateOnly' => true], false) ?>
                <?php else: ?>
                    <label><?= $e($label) ?><input class="form-control" name="<?= $e($name) ?>" dir="ltr" placeholder="۱۴۰۵/۰۹/۰۱"></label>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <p data-excel-note>اگر شماره را خالی بگذارید، از بعدِ آخرین سفارش اکسل شروع می‌شود.</p>
        <p data-print-only-note hidden>برای چاپ، شمارهٔ شروع یا هر دو تاریخ را وارد کنید. فقط سفارش‌های در حال انجام چاپ می‌شوند.</p>
        <p data-combined-note hidden>فقط سفارش‌هایی که به اکسل اضافه می‌شوند چاپ خواهند شد.</p>
        <p data-print-note hidden>برای دریافت PDF، در پنجرهٔ چاپ مرورگر «ذخیره به‌صورت PDF» را انتخاب کنید.</p>
        <div data-workbook-options <?= $hasWorkbook ? '' : 'hidden' ?>>
            <label><input type="radio" name="source" value="latest" <?= $hasWorkbook ? 'checked' : 'disabled' ?>> استفاده از آخرین اکسل ذخیره‌شده</label>
            <label><input type="radio" name="source" value="upload" <?= $hasWorkbook ? '' : 'checked' ?>> بارگذاری فایل جدید</label>
        </div>
        <label data-workbook-file <?= $hasWorkbook ? 'hidden' : '' ?>>فایل سفارش‌ها با پسوند xlsx
            <input class="form-control" type="file" name="workbook" accept=".xlsx" <?= $hasWorkbook ? 'disabled' : 'required' ?>>
        </label>
        <button class="btn btn-primary" type="submit">دریافت خروجی</button>
        <p role="status" data-workbook-status></p>
    </form>
    <table class="table dashboard-table">
        <thead><tr><th>آخرین اکسل</th><th>زمان ذخیره</th><th>دریافت فایل</th></tr></thead>
        <tbody>
            <tr data-workbook-empty <?= $hasWorkbook ? 'hidden' : '' ?>><td colspan="3">هنوز فایلی ذخیره نشده است.</td></tr>
            <tr data-workbook-saved <?= $hasWorkbook ? '' : 'hidden' ?>>
                <td>سفارش‌ها</td><td data-workbook-time><?= $e(Text::date($savedWorkbook, $zone)) ?></td>
                <td><form method="post" action="<?= $e($url(['view' => 'xlsx'])) ?>" data-download>
                    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                    <button class="btn btn-sm btn-light" name="source" value="saved">دانلود آخرین فایل</button>
                </form></td>
            </tr>
        </tbody>
    </table>
</dialog>
<form method="post" action="<?= $e($url(['view' => 'invoice'])) ?>" data-selection>
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <div class="table-toolbar">
        <span class="selection-chip" aria-live="polite"><b data-count>0</b> انتخاب‌شده</span>
        <button class="btn btn-sm btn-primary" data-selected disabled>نمایش فاکتورها</button>
        <button class="btn btn-sm btn-light" formaction="<?= $e($url(['view' => 'print'])) ?>" data-selected disabled>چاپ فاکتورها</button>
        <button type="button" class="btn btn-sm btn-light" data-workbook-open aria-haspopup="dialog">دریافت خروجی</button>
        <button class="btn btn-sm btn-outline-success" formaction="<?= $e($url(['view' => 'mark'])) ?>" data-selected disabled>علامت چاپ شده</button>
        <button class="btn btn-sm btn-outline-danger" formaction="<?= $e($url(['view' => 'unmark'])) ?>" data-selected disabled>حذف علامت چاپ</button>
        <button type="button" class="btn btn-sm btn-link" data-clear data-selected disabled>لغو انتخاب</button>
    </div>
    <p class="small text-muted px-3" role="status" data-selection-limit hidden>حداکثر ۱۰۰ سفارش را می‌توانید هم‌زمان انتخاب کنید.</p>
    <div data-other-pages></div>
<?php endif; ?>
    <div class="table-responsive">
        <table class="table dashboard-table orders-table align-middle <?= $seller ? 'seller-orders' : '' ?>" role="table">
            <thead role="rowgroup">
                <tr role="row">
                    <?php if (!$seller): ?><th scope="col">
                        <label class="select-page"><input type="checkbox" class="form-check-input" data-all aria-label="انتخاب همهٔ سفارش‌های صفحه">
                            <span>انتخاب همهٔ سفارش‌های صفحه</span></label>
                    </th><?php endif; ?>
                    <th>سفارش</th><th>گیرنده</th><th>استان / شهر</th><th>اقلام</th><th>مبلغ</th><th>درگاه</th>
                    <?php if ($channels !== []): ?><th>نوع خرید<?= $seller ? '' : ' / ثبت‌کننده' ?></th><?php endif; ?>
                    <th>وضعیت</th><?php if (!$seller): ?><th>چاپ</th><th>فاکتور</th><?php endif; ?>
                </tr>
            </thead>
            <tbody role="rowgroup">
            <?php foreach ($orders as $order): ?>
                <?php $id = (int) $order['id']; $address = $order['recipient']; $print = $tracking[$id] ?? null; ?>
                <tr class="order-row" role="row">
                    <?php if (!$seller): ?><td><input type="checkbox" class="form-check-input" name="ids[]" value="<?= $id ?>" aria-label="انتخاب سفارش <?= $id ?>"></td><?php endif; ?>
                    <td class="text-nowrap"><b class="order-number" dir="ltr">#<?= $e($order['number']) ?></b>
                        <small class="cell-subtitle"><bdi><?= $e(Text::date($order['date_utc'], $zone)) ?></bdi></small></td>
                    <td class="text-nowrap"><b><?= $e(Text::name($address)) ?></b>
                        <small class="cell-subtitle"><bdi><?= $e($order['phone']) ?></bdi></small></td>
                    <td data-field="استان / شهر"><?= $e(implode(' / ', array_filter([$address['state'] ?? '', $address['city'] ?? '']))) ?></td>
                    <td class="order-lines" data-field="اقلام">
                        <?php foreach (array_slice($order['lines'], 0, 3) as $line): ?>
                            <div><?= $e(Text::line($line)) ?></div>
                        <?php endforeach; ?>
                        <?php if (count($order['lines']) > 3): ?>
                            <small class="text-muted">و <?= count($order['lines']) - 3 ?> قلم دیگر</small>
                        <?php endif; ?>
                    </td>
                    <td class="text-nowrap amount" data-field="مبلغ"><?= $e($money($order['total'] ?? null)) ?></td>
                    <td data-field="درگاه"><?= $e($order['payment_title']) ?></td>
                    <?php if ($channels !== []): ?>
                        <td data-field="نوع خرید"><?= $e($channels[$order['channel']] ?? '') ?>
                            <?php if (!$seller && $order['owner'] !== ''): ?><small class="cell-subtitle"><?= $e($order['owner']) ?></small><?php endif; ?>
                        </td>
                    <?php endif; ?>
                    <td><span class="status-tag" data-status="<?= $e($order['status']) ?>"><?= $e($statuses[$order['status']] ?? $order['status']) ?></span></td>
                    <?php if (!$seller): ?><td class="text-nowrap" data-field="چاپ"><?= $print === null ? 'چاپ نشده' : '✓ ' . $e(Text::date($print['printed_at'], $zone, false)) ?></td>
                    <td class="text-nowrap order-actions">
                        <a class="btn btn-sm btn-light" href="<?= $e($url(['view' => 'invoice', 'ids' => $id])) ?>">نمایش</a>
                        <button class="btn btn-sm btn-light" name="single_id" value="<?= $id ?>" formaction="<?= $e($url(['view' => 'print'])) ?>">چاپ فاکتور</button>
                    </td><?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if ($orders === []): ?>
                <tr><td class="empty-state" colspan="<?= ($seller ? 7 : 10) + (int) ($channels !== []) ?>">سفارشی مطابق فیلترهای انتخابی پیدا نشد.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php if (!$seller): ?></form><?php endif; ?>
<?php
$filters = ['view' => 'orders', 'status' => $status, 'q' => $search, 'printed' => $printed, 'size' => $size,
    'channel' => $channel, 'from' => $from, 'to' => $to];
$lastPage = max(1, (int) ceil($total / $size));
$near = min($lastPage, $page);
$pages = array_unique([1, ...range(max(1, $near - 2), min($lastPage, $near + 2)), $lastPage]);
?>
<nav class="table-pagination" aria-label="صفحه‌بندی سفارش‌ها">
    <span><?= $orders === [] ? '۰ سفارش در این صفحه' : $money(($page - 1) * $size + 1) . ' تا ' . $money(min($total, $page * $size)) . ' از ' . $money($total) . ' سفارش' ?></span>
    <div class="page-links">
        <?php if ($page > 1): ?><a href="<?= $e($url($filters + ['order_page' => min($lastPage, $page - 1)])) ?>">قبلی</a><?php endif; ?>
        <?php $previous = 0; foreach ($pages as $index): ?>
            <?php if ($previous && $index - $previous > 1): ?><span aria-hidden="true">…</span><?php endif; ?>
            <?php if ($index === $page): ?>
                <span aria-current="page"><?= $index ?></span>
            <?php else: ?>
                <a aria-label="صفحهٔ <?= $index ?>" href="<?= $e($url($filters + ['order_page' => $index])) ?>"><?= $index ?></a>
            <?php endif; ?>
            <?php $previous = $index; ?>
        <?php endforeach; ?>
        <?php if ($page < $lastPage): ?><a href="<?= $e($url($filters + ['order_page' => $page + 1])) ?>">بعدی</a><?php endif; ?>
    </div>
</nav>
</section>
