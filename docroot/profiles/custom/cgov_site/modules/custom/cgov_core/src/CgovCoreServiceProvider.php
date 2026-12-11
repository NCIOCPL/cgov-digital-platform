<?php

declare(strict_types=1);

namespace Drupal\cgov_core;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;

/**
 * Alters container parameters for the CGov platform.
 */
final class CgovCoreServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    // Drupal 11 core only allows .json through the module stream wrapper by
    // default. We also serve:
    // - svg: embed button icons and the NCIDS header logo.
    // - png: cgov_image placeholder images, and image.settings preview_image
    //   (module://image/sample.png) on sites installed with the D10 patch.
    // The parameter does not exist on Drupal 10, where the wrapper comes from
    // a core patch with no extension check.
    $parameter = 'stream_wrapper.allowed_file_extensions';
    if (!$container->hasParameter($parameter)) {
      return;
    }
    $allowed = $container->getParameter($parameter);
    $allowed['module'] = array_values(array_unique([...($allowed['module'] ?? []), 'svg', 'png']));
    $container->setParameter($parameter, $allowed);
  }

}
