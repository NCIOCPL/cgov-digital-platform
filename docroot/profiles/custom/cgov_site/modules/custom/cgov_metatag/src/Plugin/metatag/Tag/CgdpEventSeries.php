<?php

namespace Drupal\cgov_metatag\Plugin\metatag\Tag;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\metatag\Attribute\MetatagTag;
use Drupal\metatag\MetatagType;
use Drupal\metatag\Plugin\metatag\Tag\MetaNameBase;

/**
 * Cgdp Event Series.
 */
#[MetatagTag(
  id: 'cgdp_event_series',
  label: new TranslatableMarkup('Cgdp Event Series'),
  name: 'cgdp.eventSeries',
  group: 'cgdpAdvanced_advanced',
  type: MetatagType::Label,
  description: new TranslatableMarkup('Cgdp Event Series Meta Properties.'),
  weight: 6,
)]
class CgdpEventSeries extends MetaNameBase {
  // Just a placeholder class for a plugin.
}
