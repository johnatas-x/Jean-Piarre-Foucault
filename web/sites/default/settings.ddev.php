<?php

// This will prevent Drupal from setting read-only permissions on sites/default.
$settings['skip_permissions_hardening'] = TRUE;

// This will ensure the site can only be accessed through the intended host names:
// DDEV router, direct ports (ddev describe) and tunnels (ddev share).
$settings['trusted_host_patterns'] = [
  '^.+\.ddev\.site$',
  '^127\.0\.0\.1$',
  '^localhost$',
  '^.+\.trycloudflare\.com$',
  '^.+\.ngrok(?:-free)?\.(?:app|dev)$',
];

// Enable verbose logging for errors.
// https://www.drupal.org/forum/support/post-installation/2018-07-18/enable-drupal-8-backend-errorlogdebugging-mode
$config['system.logging']['error_level'] = 'verbose';
