<?php

namespace app\espai\wordpress;

final class SubjectFilters {

  const PARAMETER = 'f_subjects_ss';

  // Keep the existing raw URL values for single subjects. Use stable keys for
  // groups so a legacy URL for "Ethik" still searches that exact raw value.
  private const OPTIONS = [
    'Biologie' => ['Biologie', ['Biologie']],
    'Chemie' => ['Chemie', ['Chemie']],
    'Deutsch' => ['Deutsch', ['Deutsch']],
    'Englisch' => ['Englisch', ['Englisch']],
    'group:ethik' => ['Ethik', ['Ethik', 'Ehtik', 'Ethik, Lebenskunde', 'Lebenskunde']],
    'Französisch' => ['Französisch', ['Französisch']],
    'group:gemeinschaftskunde' => [
      'Gemeinschaftskunde (GK/GRW)',
      ['Gemeinschaftskunde', 'Gemeinschaftskunde/Gemeinschaftskunde', 'Politik', 'Sozialkunde']
    ],
    'Geographie' => ['Geographie', ['Geographie']],
    'Geschichte' => ['Geschichte', ['Geschichte']],
    'Informatik' => ['Informatik', ['Informatik']],
    'Kunst' => ['Kunst', ['Kunst']],
    'Mathematik' => ['Mathematik', ['Mathematik']],
    'group:medienbildung' => ['Medienbildung', ['Medienkunde', 'Medienbildung']],
    'Musik' => ['Musik', ['Musik']],
    'group:paedagogik-psychologie' => ['Pädagogik / Psychologie', ['Pädagogik', 'Psychologie']],
    'Philosophie' => ['Philosophie', ['Philosophie']],
    'Physik' => ['Physik', ['Physik']],
    'Religion' => ['Religion', ['Religion']],
    'Sachunterricht' => ['Sachunterricht', ['Sachunterricht']],
    'Spanisch' => ['Spanisch', ['Spanisch']],
    'Sport' => ['Sport', ['Sport']],
    'Technik' => ['Technik / Computer', ['Technik']],
    'Türkisch' => ['Türkisch (Herkunftssprache)', ['Türkisch']],
    'Wirtschaft' => ['Wirtschaftskunde', ['Wirtschaft']],
    'group:wth' => [
      'Wirtschaft-Technik-Haushalt/Soziales (WTH)',
      ['Wirtschaft-Arbeit-Wirtschaft-Arbeit-Technik (WAT)', 'Technik (Wirtschaft-Arbeit-Wirtschaft-Arbeit-Technik (WAT))']
    ],
  ];

  public static function selectedGroups($selection) {
    $groups = [];
    foreach ($selection as $key) {
      $originals = self::OPTIONS[$key][1] ?? [];
      if (count($originals) > 1) {
        $groups[$key] = $originals;
      }
    }
    return $groups;
  }

  public static function availableOptions($available, $selection) {
    $options = [];
    foreach (self::OPTIONS as $key => [$label, $originals]) {
      if (in_array($key, $selection, true) || array_intersect($originals, $available)) {
        $options[$key] = $label;
      }
    }
    return $options;
  }

  public static function legacyValues($selection) {
    return array_values(array_diff($selection, array_keys(self::OPTIONS)));
  }
}
