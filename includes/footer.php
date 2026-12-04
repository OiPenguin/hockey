<?php
declare(strict_types=1);
?>
</main>

<footer class="bunn">
    <div class="bunn__indre">
        <span><?= h(innstilling('sitenavn', 'Hockey-app')) ?> <?= h(APP_VERSION) ?></span>
        <span class="bunn__sep">·</span>
        <span>Åpen kildekode – <a href="https://github.com/OiPenguin/hockey-app" target="_blank" rel="noopener">GitHub</a></span>
        <?php if (har_rolle(2)): ?>
            <span class="bunn__sep">·</span>
            <a href="<?= url('admin') ?>">Adminpanel</a>
        <?php endif; ?>
    </div>
</footer>

<script src="<?= url('public/js/main.js') ?>?v=<?= APP_VERSION ?>"></script>
</body>
</html>
