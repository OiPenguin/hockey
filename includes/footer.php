<?php
declare(strict_types=1);
?>
</main>

<footer class="bunn">
    <div class="bunn__indre">
        <span><?= h(innstilling('sitenavn', 'Hockey-app')) ?> v<?= h(APP_VERSION) ?></span>
        <span class="bunn__sep">·</span>
        <span>Åpen kildekode (MIT) – <a href="https://github.com/OiPenguin/hockey" target="_blank" rel="noopener">GitHub</a></span>
    </div>
</footer>

<script src="<?= asset_url('public/js/main.js') ?>?v=<?= APP_VERSION ?>"></script>
</body>
</html>
