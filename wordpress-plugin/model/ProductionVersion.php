<?php

namespace app\espai\wordpress;

class ProductionVersion {

  public $id;
  public $versionName;
  public $mediaFormat;
  public $spokenLanguage;
  public $audioDescription;
  public $subtitles;
  public $closedCaption;

  private const LANGUAGE_NAMES = [
    'deu' => ['Deutsch', 'Deutsche'],
    'eng' => ['Englisch', 'Englische'],
    'fra' => ['Französisch', 'Französische'],
    'spa' => ['Spanisch', 'Spanische'],
    'ara' => ['Arabisch', 'Arabische'],
    'ukr' => ['Ukrainisch', 'Ukrainische'],
  ];

  private static function languageCode($value) {
    $code = is_string($value) ? strtolower(trim($value)) : '';
    return match ($code) {
      'de', 'ger', 'deutsch' => 'deu',
      'en', 'englisch' => 'eng',
      'fr', 'fre', 'französisch' => 'fra',
      'es', 'spanisch' => 'spa',
      'ar', 'arabisch' => 'ara',
      'uk', 'ukrainisch' => 'ukr',
      default => $code,
    };
  }

  /** Fill presentation metadata from exactly the same version of this film. */
  public static function forEvent($event) {
    $version = $event->version ?? null;
    if (!is_object($version) || empty($version->id)) {
      return $version;
    }

    $matches = array_filter($event->production->versions ?? [], static fn($candidate) =>
        isset($candidate->id) && (string) $candidate->id === (string) $version->id);
    if (count($matches) !== 1) {
      return $version;
    }

    $catalog = reset($matches);
    $resolved = clone $version;
    foreach (['spokenLanguage', 'subtitles', 'audioDescription', 'closedCaption'] as $field) {
      $resolved->$field ??= $catalog->$field ?? null;
    }
    return $resolved;
  }

  public static function filterValue($version) {
    $name = trim((string) ($version->versionName ?? ''));
    if ($name !== '') {
      return $name;
    }

    // Espai indexes blank names as "deutsche Fassung". Check the event metadata first.
    if (self::languageCode($version->spokenLanguage ?? null) === 'deu'
        && trim((string) ($version->subtitles ?? '')) === ''
        && empty($version->audioDescription)
        && empty($version->closedCaption)) {
      return 'deutsche Fassung';
    }

    return '';
  }

  // Keep the original value for the search and the reservation payload.
  public static function displayName($version) {
    $name = trim((string) ($version->versionName ?? ''));
    if ($name === '') {
      return self::label(self::filterValue($version));
    }

    $language = self::LANGUAGE_NAMES[self::languageCode($version->spokenLanguage ?? null)] ?? null;
    if ($name === 'Originalfassung' && $language !== null) {
      return $language[1] . ' Originalfassung';
    }

    if ($name === 'deu UT' || $name === 'eng UT') {
      $expected = $name === 'deu UT' ? 'deu' : 'eng';
      $reported = self::languageCode($version->subtitles ?? null);
      if ($reported !== '' && $reported !== $expected) {
        return 'Fassung mit Untertiteln';
      }
      if ($language !== null) {
        return $language[0] . ($expected === 'deu' ? ' mit deutschen Untertiteln' : ' mit englischen Untertiteln');
      }
    }
    return self::label($name);
  }

  public static function label($value) {
    $name = trim((string) $value);
    $labels = [
      'deutsche Fassung' => 'Deutsche Fassung',
      'ohne Dialog' => 'Ohne Dialog',
      'Originalfassung (eng, deu UT)' => 'Englische Originalfassung mit deutschen Untertiteln',
      'Originalfassung (fra, deu UT)' => 'Französische Originalfassung mit deutschen Untertiteln',
      'Originalfassung (es, deu UT)' => 'Spanische Originalfassung mit deutschen Untertiteln',
      'Originalfassung (ara, deu UT)' => 'Arabische Originalfassung mit deutschen Untertiteln',
      'Originalfassung (fr, ukr)' => 'Originalfassung (Französisch, Ukrainisch)',
      'deu UT' => 'Deutsche Untertitel',
      'eng UT' => 'Englische Untertitel',
      'deu, mit deu barrierefreien UT' => 'Deutsche Fassung mit barrierefreien deutschen Untertiteln',
    ];

    return $labels[$name] ?? $name;
  }

  public static function of($version) {

    $result = new ProductionVersion();
    foreach ($version ?? [] as $key => $value) {
      $result->$key = $value;
    }

    return $result;
  }

}
