<?php
declare(strict_types=1);
// Adminmenyen. Vises som sidemeny på PC. På mobil er sidemenyen skjult,
// og de samme lenkene ligger i skuffemenyen fra hamburgeren øverst til venstre
// (se includes/header.php).
?>
<nav class="admin-sidemeny" aria-label="Adminnavigasjon">
    <?php admin_meny_lenker(); ?>
</nav>
