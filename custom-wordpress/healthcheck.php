<?php
// Simple, dependency-free healthcheck endpoint used by the readiness/liveness probes.
// Placed at wp-content/healthcheck.php -> reachable at /wp-content/healthcheck.php
// Returns 200 only if PHP is alive; kept intentionally free of DB calls so that
// liveness (is the process alive) stays separate from readiness (is the app usable).
http_response_code(200);
header('Content-Type: text/plain');
echo "OK";
