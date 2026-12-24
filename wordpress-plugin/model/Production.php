<?php

namespace app\espai\wordpress;

class Production {

  public $id;
  public $productionType;
  public $title;
  public $subtitle;
  public $description;
  public $durationInMinutes;
  public $rating;
  public $recommendedAge;

  public $metadata = [];
  public $versions = [];
  public $attachments = [];
  
  public static function getById($productionId, $forCatalog = false) {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $path = '/webservice/season/' . $espai->seasonId . '/productions/' . $productionId;
    $production = $forCatalog ? $httpClient->getJson($path) : $httpClient->GET($path);

    if ($forCatalog && (!is_numeric($production->id ?? null) || !is_string($production->title ?? null))) {
      return null;
    }

    return self::of($production);
  }

  public static function list($productionTypeId) {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $productions = $httpClient->GET('/webservice/season/' . $espai->seasonId . '/productions?productionTypeId=' . $productionTypeId);

    return self::convertList($productions);
  }

  public static function listForVenue($venueSlug) {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $productions = $httpClient->GET('/webservice/season/' . $espai->seasonId . '/venues/' . $venueSlug . '/productions');

    return self::convertList($productions);
  }

  public static function getPoster($productionId, $width = 400, $height = 300) {
    $espai = Espai::getInstance();
    return $espai->baseUrl . 'webservice/attachments/first/fit/production/' . $productionId . '/Poster/' . $width . '/' . $height;
  }

  public static function convertList($productionList) {
    $result = [];
    foreach ($productionList as $e) {
      $result[] = self::of($e);
    }

    return $result;
  }

  public static function validAttachment($attachment) {
    return is_object($attachment) && is_string($attachment->category ?? null)
        && trim($attachment->category) !== '' && is_string($attachment->location ?? '');
  }

  public static function of($production) {
    $result = new Production();

    foreach ($production ?? [] as $key => $value) {
      if (property_exists($result, $key)) {
        switch ($key) {
          case 'metadata':
            $result->$key = [];
            foreach (is_array($value) ? $value : [] as $metadata) {
              $field = $metadata->productionMetaField ?? null;
              if (is_string($field->name ?? null) && property_exists($metadata, 'value')) {
                $result->$key[$field->name] = [
                    'label' => $field->label ?? $field->name,
                    'value' => $metadata->value,
                ];
              }
            }
            break;
          case 'versions':
            $result->$key = [];
            foreach (is_array($value) ? $value : [] as $version) {
              $result->$key[] = ProductionVersion::of($version);
            }
            break;
          case 'attachments':
            $result->$key = [];
            foreach (is_array($value) ? $value : [] as $attachment) {
              if (!self::validAttachment($attachment)) {
                continue;
              }
              $currentAttachment = Attachment::of($attachment);
              if (!isset($result->$key[$currentAttachment->category])) {
                $result->$key[$currentAttachment->category] = [];
              }
              $result->$key[$currentAttachment->category][] = $currentAttachment;
            }
            break;
          default:
            $result->$key = $value;
            break;
        }
      }
    }

    return $result;
  }
}
