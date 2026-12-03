<?php defined('ABSPATH') || exit; ?>
<div class="filter-field date-field" data-persian-picker data-today="<?= $e($today) ?>">
    <label class="field-label" for="date-<?= $e($name) ?>"><?= $e($label) ?></label>
    <div class="date-input">
        <input class="form-control" id="date-<?= $e($name) ?>" dir="ltr" name="<?= $e($name) ?>" value="<?= $e($value) ?>"
            placeholder="۱۴۰۵/۰۹/۰۱ ۱۳:۳۰" autocomplete="off" required>
        <button type="button" class="calendar-trigger" data-calendar-trigger aria-label="باز کردن تقویم شمسی، <?= $e($label) ?>"
            aria-haspopup="dialog" aria-expanded="false" aria-controls="calendar-<?= $e($name) ?>" hidden>
            <span class="calendar-icon" aria-hidden="true"></span>
        </button>
    </div>
    <div id="calendar-<?= $e($name) ?>" class="calendar-popover" role="dialog" aria-label="تقویم شمسی، <?= $e($label) ?>" data-calendar hidden>
        <div class="calendar-header">
            <button type="button" dir="ltr" data-calendar-step="-1" aria-label="ماه قبل">›</button>
            <div class="calendar-month">
                <select aria-label="ماه شمسی" data-calendar-month></select>
                <input type="number" dir="ltr" min="1" max="3000" aria-label="سال شمسی" data-calendar-year>
            </div>
            <button type="button" dir="ltr" data-calendar-step="1" aria-label="ماه بعد">‹</button>
        </div>
        <div class="calendar-weekdays" aria-hidden="true"><span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span>ج</span></div>
        <div class="calendar-days" data-calendar-days></div>
        <div class="calendar-footer">
            <label for="time-<?= $e($name) ?>">ساعت</label>
            <input id="time-<?= $e($name) ?>" type="time" dir="ltr" data-calendar-time>
            <button type="button" class="btn btn-sm btn-link" data-calendar-today>امروز</button>
            <button type="button" class="btn btn-sm btn-primary" data-calendar-apply>تأیید</button>
        </div>
    </div>
</div>
