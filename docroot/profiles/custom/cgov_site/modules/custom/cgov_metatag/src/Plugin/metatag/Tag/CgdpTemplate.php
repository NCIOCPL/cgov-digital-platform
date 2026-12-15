<?php

namespace Drupal\cgov_metatag\Plugin\metatag\Tag;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\metatag\Attribute\MetatagTag;
use Drupal\metatag\MetatagType;
use Drupal\metatag\Plugin\metatag\Tag\MetaNameBase;

/**
 * Cgdp Template.
 */
#[MetatagTag(
  id: 'cgdp_template',
  label: new TranslatableMarkup('Cgdp Template'),
  name: 'cgdp.template',
  group: 'cgdpAdvanced_advanced',
  type: MetatagType::Label,
  description: new TranslatableMarkup('Cgdp Template Meta Properties.'),
  weight: 6,
)]
class CgdpTemplate extends MetaNameBase {
  // Just a placeholder class for a plugin.
}
