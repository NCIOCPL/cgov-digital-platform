<?php

namespace Drupal\cgov_metatag\Plugin\metatag\Group;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\metatag\Attribute\MetatagGroup;
use Drupal\metatag\Plugin\metatag\Group\GroupBase;

/**
 * Provides a plugin for the 'Cgdp Additional Tags' meta tag group.
 */
#[MetatagGroup(
  id: 'cgdpAdvanced_advanced',
  label: new TranslatableMarkup('Cgdp Additional Tags'),
  description: new TranslatableMarkup('These tags are not part of the Metadata Element Set but may be useful for certain scenarios.'),
  weight: 4,
)]
class CgdpAdvanced extends GroupBase {
  // Just a placeholder class for a plugin.
}
