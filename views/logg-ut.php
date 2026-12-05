<?php
declare(strict_types=1);
husket_innlogging_slett();
logg_ut();
header('Location: ' . url('logg-inn'));
exit;
