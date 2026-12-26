<?php
declare(strict_types=1);
?>
</main>

<footer class="bunn">
    <div class="bunn__indre">
        <span><?= h(innstilling_global('app_navn', innstilling('sitenavn', 'Hockey-app'))) ?> v<?= h(APP_VERSION) ?></span>
        <span class="bunn__sep">·</span>
        <span>© <?= date('Y') ?> Lars Arnesen Termonukleære Industrier</span>
        <span class="bunn__sep">·</span>
        <span><a href="https://github.com/OiPenguin/hockey/blob/main/LICENSE" target="_blank" rel="noopener">MIT</a> – <a href="https://github.com/OiPenguin/hockey" target="_blank" rel="noopener">GitHub</a></span>
    </div>
</footer>

<script src="<?= asset_url('public/js/main.js') ?>?v=<?= APP_VERSION ?>"></script>
<script src="<?= asset_url('public/js/flatpickr.min.js') ?>?v=<?= APP_VERSION ?>"></script>
<script src="<?= asset_url('public/js/flatpickr-no.js') ?>?v=<?= APP_VERSION ?>"></script>
<script>
flatpickr.localize(flatpickr.l10ns.no);
document.querySelectorAll('input[type="date"]').forEach(function (el) {
    flatpickr(el, {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'd.m.Y',
        disableMobile: false,
        allowInput: true,
    });
});
</script>
</body>
</html>
