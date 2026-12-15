<?php

namespace Drupal\cgov_metatag\Plugin\metatag\Tag;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\metatag\Attribute\MetatagTag;
use Drupal\metatag\MetatagType;
use Drupal\metatag\Plugin\metatag\Tag\MetaNameBase;

/**
 * Cgdp Domain.
 */
#[MetatagTag(
  id: 'cgdp_domain',
  label: new TranslatableMarkup('Cgdp Domain'),
  name: 'cgdp.domain',
  group: 'cgdpAdvanced_advanced',
  type: MetatagType::Label,
  description: new TranslatableMarkup('Cgdp Domain Meta Properties.'),
  weight: 6,
)]
class CgdpDomain extends MetaNameBase {
  // Just a placeholder class for a plugin.
}
