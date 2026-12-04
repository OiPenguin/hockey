<?php
declare(strict_types=1);
$sidetittel = 'Side ikke funnet';
require __DIR__ . '/../includes/header.php';
?>
<div class="side-innhold" style="text-align:center;padding-top:3rem">
    <h1 style="font-size:4rem;color:var(--gra-200)">404</h1>
    <h2>Side ikke funnet</h2>
    <p style="color:var(--gra-600);margin-top:1rem">Siden du leter etter finnes ikke.</p>
    <div class="knapp-rad" style="justify-content:center;margin-top:2rem">
        <a href="<?= url() ?>" class="knapp knapp--sekunder">Tilbake til forsiden</a>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
