<?php
/**
 * SPDX-License-Identifier: MIT
 */
header('content-type: text/html; charset=utf-8', true);
$t = $this->data['Page']['title'];
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#10233a">
<title><?= __h($t) ?> | Hightower</title><link rel="stylesheet" href="/css/smoke-os.css"></head>
<body class="tx">
<?php if ( ! empty($_SESSION['Contact']['id'])) { ?>
<nav class="tx-nav"><b>Hightower</b><?php foreach ([ '/texas' => 'Today', '/pos' => 'Register', '/texas/stock' => 'Stock', '/texas/checks' => 'Checks', '/texas/packet' => 'Bank packet', '/texas/staff' => 'Staff', '/texas/settings' => 'Settings' ] as $u => $n) { printf('<a href="%s"%s>%s</a>', $u, $n === $t ? ' aria-current="page"' : '', $n); } ?><a class="end" href="/auth/shut">Sign out</a></nav>
<?php } ?>
<main><?= $this->block('session-flash.php') ?><?= $this->body ?></main>
</body></html>
