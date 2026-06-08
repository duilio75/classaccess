<?php

namespace Drupal\classaccess\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Provides autocomplete suggestions for nodes managed by Class Access.
 */
class AutocompleteController extends ControllerBase {

  /**
   * Returns JSON autocomplete suggestions for nodes.
   *
   * Filters by content types enabled in Class Access settings.
   */
  public function nodeAutocomplete(Request $request): JsonResponse {
    $string = $request->query->get('q', '');
    $matches = [];

    if ($string === '') {
      return new JsonResponse($matches);
    }

    $config = \Drupal::config('classaccess.settings');
    $types = $config->get('types') ?: [];

    if (empty($types)) {
      return new JsonResponse($matches);
    }

    $database = \Drupal::database();
    $query = $database->select('node_field_data', 'nfd')
      ->fields('nfd', ['nid', 'title'])
      ->condition('nfd.type', $types, 'IN')
      ->condition('nfd.default_langcode', 1)
      ->range(0, 50);

    // Accept a numeric NID or a title string.
    if (is_numeric($string)) {
      $query->condition('nfd.nid', (int) $string);
    }
    else {
      $query->condition('nfd.title', '%' . $database->escapeLike($string) . '%', 'LIKE');
    }

    $result = $query->execute();
    foreach ($result as $node) {
      $label = $node->nid . ' : ' . $node->title;
      $matches[] = ['value' => $label, 'label' => $label];
    }

    return new JsonResponse($matches);
  }

}
