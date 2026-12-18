<?php

namespace Drupal\cgov_metatag\Plugin\metatag\Tag;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\metatag\Attribute\MetatagTag;
use Drupal\metatag\MetatagType;
use Drupal\metatag\Plugin\metatag\Tag\MetaNameBase;

/**
 * Cgdp Event Group.
 */
#[MetatagTag(
  id: 'cgdp_event_group',
  label: new TranslatableMarkup('Cgdp Event Group'),
  name: 'cgdp.eventGroup',
  group: 'cgdpAdvanced_advanced',
  type: MetatagType::Label,
  description: new TranslatableMarkup('Cgdp Event Group Meta Properties.'),
  weight: 6,
)]
class CgdpEventGroup extends MetaNameBase {
  // Just a placeholder class for a plugin.
}
