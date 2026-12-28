<?php
/**
 * One shop on one server, no other OpenTHC services. Copy to etc/config.php.
 * Passwords come from the environment, never from this file.
 */
$sql = [
	'hostname' => getenv('SMOKE_SQL_HOST') ?: '127.0.0.1',
	'username' => getenv('SMOKE_SQL_USER') ?: 'smoke',
	'password' => getenv('SMOKE_SQL_PASS') ?: '',
	'database' => getenv('SMOKE_SQL_NAME') ?: 'smoke',
];
return [
	'auth' => [ 'local' => true ],
	'texas' => [ 'enabled' => true, 'hold_federal' => true ],
	'database' => [ 'auth' => $sql, 'main' => $sql ],
	'redis' => [ 'hostname' => getenv('SMOKE_REDIS_HOST') ?: '127.0.0.1' ],
	'openthc' => [ 'pos' => [ 'id' => 'smoke-os', 'origin' => getenv('SMOKE_ORIGIN') ?: 'http://localhost:8080' ] ],
];
