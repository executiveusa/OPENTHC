<?php $this->layout_file = APP_ROOT . '/view/_layout/texas.php'; ?>
<form class="tx-sign" method="post" action="/auth/open">
<h1>Hightower</h1>
<label for="u">Email</label><input id="u" name="username" type="email" autocomplete="username" required autofocus>
<label for="p">Password</label><input id="p" name="password" type="password" autocomplete="current-password" required>
<button>Sign in</button>
</form>
