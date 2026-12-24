<?php

namespace app\espai\wordpress;

require_once __DIR__ . '/ScreeningFilters.php';

class EventListShortcode {

  private const DISCUSSION_REQUEST_ID = 9001;

  public static function init() {
    add_shortcode('espai_events', array(get_called_class(), 'do_shortcode'));
  }

  public static function do_shortcode($args) {

    if (is_admin()) {
      return;
    }

    $espai = Espai::getInstance();
    $filter = [];

    if (isset($args['seasonid'])) {
      $filter['seasonId'] = $args['seasonid'];
    } else {
      $filter['seasonId'] = $espai->seasonId;
    }

    if (isset($args['venueid'])) {
      $filter['venueId'] = $args['venueid'];
    }

    if (isset($args['productionid'])) {
      $filter['productionId'] = $args['productionid'];
    }

    if (isset($args['serialid'])) {
      $filter['eventSerialId'] = $args['serialid'];
    }

    if (isset($args['productiontypeid'])) {
      $filter['productionTypeId'] = $args['productiontypeid'];
    }

    if (isset($args['date'])) {
      $filter['date'] = $args['date'];
    }

    if (isset($args['showpast'])) {
      $filter['showPast'] = $args['showpast'];
    }

    $eventList = Event::listFiltered($filter);
    ob_start();
    self::render($eventList, !isset($args['venueid']), !isset($args['productionid']));
    return ob_get_clean();
  }

  private static function renderChildEvents($event, $canBook) {
    $labels = [];
    foreach ($event->childEvents ?? [] as $child) {
      // Check availability per request, not for the entire list.
      $isRequest = (int) ($child->production->id ?? 0) === self::DISCUSSION_REQUEST_ID;
      if ($isRequest && empty($child->mandatory)) {
        $places = array_sum((array) ($child->availableTickets ?? []));
        if (!$canBook || empty($child->reservable) || $places <= 0) {
          continue;
        }
      }

      $title = trim((string) ($child->title ?? ''));
      if (!empty($child->mandatory) && $title === 'Filmgespräch anfragen') {
        $title = 'Filmgespräch';
      }
      if ($title !== '') {
        $labels[] = $title . (!empty($child->mandatory) ? ' (fester Bestandteil)' : '');
      }
    }

    if ($labels) { ?>
      <ul>
        <?php foreach ($labels as $label) { ?>
          <li><?= esc_html($label) ?></li>
        <?php } ?>
      </ul>
    <?php }
  }

  public static function render($eventList, $showVenue = true, $showProduction = true, $highlight = null) {

    if ($eventList === null) {
      echo '<p role="status" class="espai-api-error">Die Vorstellungen können derzeit nicht geladen werden. Bitte versuchen Sie es später erneut.</p>';
      return;
    }

    if ($showVenue && !$showProduction) {
      echo '<div id="espai-termine"></div>';
      $filtered = ScreeningFilters::forFilm($eventList);
      if (!$filtered && $eventList) {
        echo '<p class="empty">Für diese Auswahl gibt es keine passenden Vorstellungen.</p>';
        return;
      }
      $eventList = $filtered;
    } elseif (isset($_GET['city']) || isset($_GET['venue'])) {
      $eventList = array_filter($eventList, static function ($event) {
        return (!isset($_GET['city']) || $_GET['city'] === $event->venue->city)
            && (!isset($_GET['venue']) || $_GET['venue'] === $event->venue->slug);
      });
    }

    if (empty($eventList)) { ?>
      <p class="empty">Im Moment finden keine Veranstaltungen statt.</p>
    <?php } else { ?>
          <?php $old_date = 'START'; ?>
          <?php foreach ($eventList as $event) { ?>
            <?php if ($old_date != $event->date) { ?>
              <?php if ($old_date != 'START') { ?>
                  </tbody>
                </table>
              <?php } ?>

              <?php $old_date = $event->date ?>

              <h4><?= EspaiPlugin::formatDate($event->date) ?></h4>
              <table class="espai-table espai-event-table">
                <thead>
                  <tr>
                    <th>Uhrzeit</th>
                    <?php if ($showProduction) { ?>
                      <th>Thema</th>
                    <?php } ?>
                    <?php if ($showVenue) { ?>
                      <th>Ort</th>
                    <?php } ?>
                    <th>freie Sitzplätze</th>
                    <th>freie Rollstuhlplätze</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
            <?php } ?>
            <?php
              $versionName = ProductionVersion::displayName(ProductionVersion::forEvent($event));
              $canBook = CheckoutEvent::canBookFromList($event);
            ?>
            <tr<?= (isset($highlight) && $event->id == $highlight) ? ' class="espai_highlighted"' : '' ?>>
              <td class="espai-event-table-time">
                <?= EspaiPlugin::formatTime($event->time) ?> Uhr
              </td>
              <?php if ($showProduction) { ?>
                <td class="espai-event-production"<?= $showVenue ? ' data-title="Thema:"' : '' ?>>
                  <a href="<?= trailingslashit(get_home_url()) ?>filme/<?= \app\espai\wordpress\EspaiPlugin::slugify($event->title) . '-' . $event->production->id ?>?highlight=<?= $event->id ?>">
                    <?php if ($event->eventSerial !== null) { ?>
                      <span class="espai-event-serial"><?= esc_html($event->eventSerial->name ?? '') ?></span>
                    <?php } ?>
                    <?= esc_html($event->title) ?> <?= $versionName !== '' ? '(' . esc_html($versionName) . ')' : '' ?>
                  </a>
                  <?php self::renderChildEvents($event, $canBook); ?>
                </td>
              <?php } ?>
              <?php if ($showVenue) { ?>
                <td class="espai-event-venue"<?= $showProduction ? ' data-title="Ort:"' : '' ?>>
                  <?php
                    $venue = $event->venue;
                    $label = implode(', ', array_filter([trim($venue->name ?? ''), trim($venue->city ?? '')], 'strlen'));
                    // Match the actual WordPress route. A missing slug is not a link to the cinema.
                    if ($label !== '' && preg_match('/^[a-z0-9-]+$/D', $venue->slug ?? '')) { ?>
                      <a href="<?= esc_url(get_home_url() . '/orte/' . $venue->slug) ?>"><?= esc_html($label) ?></a>
                  <?php } else { ?>
                      <?= esc_html($label !== '' ? $label : 'Spielstätte nicht angegeben') ?>
                  <?php } ?>
                  <?php if (!$showProduction) { ?>
                    <?php if ($versionName !== '') { ?>
                      <div class="espai-event-version"><?= esc_html($versionName) ?></div>
                    <?php } ?>
                    <?php if ($event->eventSerial !== null) { ?>
                      <span class="espai-event-serial"><?= esc_html($event->eventSerial->name ?? '') ?></span>
                    <?php } ?>
                    <?php self::renderChildEvents($event, $canBook); ?>
                  <?php } ?>
                </td>
              <?php } ?>

                <td class="espai-event-table-seats" data-title="freie Sitzplätze:"><?= ($event->reservable && isset($event->availableTickets->Sitzplatz)) ? $event->availableTickets->Sitzplatz : '' ?></td>
                <td class="espai-event-table-seats" data-title="freie Rollstuhlplätze:"><?= ($event->reservable && isset($event->availableTickets->Rollstuhlplatz)) ? $event->availableTickets->Rollstuhlplatz : '' ?></td>
                <td class="espai-event-table-reservation">
                  <?php if ($canBook) { ?>
                  <a href="<?= trailingslashit(get_home_url()) ?>buchen/veranstaltung/<?= EspaiPlugin::slugify($event->title) ?>-<?= $event->id ?>" rel="nofollow" class="button">
                      buchen
                    </a>
                  <?php } ?>
                </td>
              </tr>
          <?php } ?>
        </tbody>
      </table>
    <?php
    }
  }
}
