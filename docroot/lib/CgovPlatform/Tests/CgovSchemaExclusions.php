<?php

namespace CgovPlatform\Tests;

/**
 * A custom class containing schema exclusions test cases.
 */
class CgovSchemaExclusions {

  /**
   * An array of config object names that are excluded from schema checking.
   *
   * @var string[]
   */
  public static $configSchemaCheckerExclusions = [
    // See https://www.drupal.org/project/adobe_dtm/issues/3117875
    // for the tracked issue.
    'adobe_dtm.settings',
    'views.view.samlauth_map',
    // Views: content, moderated content, media, and moderated media
    // were missing time_diff schema definition. Error:
    // display.default.display_options.fields.changed.settings.time_diff.description
    // missing schema.
    'views.view.content',
    'views.view.moderated_content',
    'views.view.media',
    'views.view.moderated_media',
  ];

}
