<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Plugin\Menu;

use Drupal\Core\Menu\MenuLinkDefault;
use Drupal\Core\Url;

/**
 * Menu link displayed to everyone, even without access to its route.
 *
 * The menu tree only checks the access of routed links: the URL is turned
 * into an unrouted one (same path, path processing kept for the language
 * prefix). The route still drives the active trail; the page itself checks
 * the access (403).
 */
class PublicMenuLink extends MenuLinkDefault {

  /**
   * {@inheritdoc}
   *
   * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
   */
  public function getUrlObject($title_attribute = TRUE): Url {
    $url = parent::getUrlObject($title_attribute);

    if (!$url->isRouted()) {
      return $url;
    }

    return Url::fromUri('base:/' . $url->getInternalPath(), ['path_processing' => TRUE] + $url->getOptions());
  }

}
