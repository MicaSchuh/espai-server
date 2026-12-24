<?php

namespace app\espai\wordpress;

class ReservationForm {

  public $name;
  public $termsConditionsUrl;
  public $privacyUrl;
  public $fields;
  
  public static function getReservationForm($reservation) {
    $espai = Espai::getInstance();
    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $reply = $httpClient->POSTWithStatus('/webservice/reservations/reservationForm', ['event' => $reservation->event->id]);
    if (!$reply['transportOk'] || $reply['httpStatus'] !== 200 || !$reply['jsonValid']) {
      return null;
    }
    $form = $reply['data'];
    // The server returns a list even for a form without extra questions.
    if (!is_object($form) || !is_array($form->fields ?? null)) {
      return null;
    }

    $names = [];
    foreach ($form->fields as $field) {
      if (!is_object($field) || !is_string($field->name ?? null) || trim($field->name) === ''
          || isset($names[$field->name]) || !is_string($field->label ?? null)
          || !is_string($field->type ?? null) || trim($field->type) === ''
          || !is_bool($field->required ?? null)) {
        return null;
      }
      if ($field->type === 'DROPDOWN') {
        $presets = $field->presets ?? [];
        if (!is_array($presets) || array_filter($presets, fn($value) => is_string($value) && trim($value) !== '') !== $presets
            || ($field->required && !$presets)) {
          return null;
        }
        $field->presets = $presets;
      }
      $names[$field->name] = true;
    }
    return $form;
  }
  
  public static function of($form) {
    $result = new ReservationFormField();
    
    foreach ($form as $key => $value) {
      if (property_exists($result, $key)) {
        switch ($key) {
          case "fields":
            $result->$key = [];
            foreach ($value as $item) {
              $result->$key[] = ReservationFormField::of($item);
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

class ReservationFormField {

  public $label;
  public $name;
  public $presets;
  public $required;
  
  public static function of($field) {
    $result = new ReservationFormField();
    
    foreach ($field as $key => $value) {
      if (property_exists($result, $key)) {
        switch ($key) {
          case "presets":
            $result->$key = [];
            foreach ($value as $item) {
              $result->$key[] = $item;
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
