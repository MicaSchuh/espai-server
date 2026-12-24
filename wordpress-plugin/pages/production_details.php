<?php

$productionId = get_query_var('espai_production_id');
$highlight_id = isset($_GET['highlight']) ? $_GET['highlight'] : -1;
$production = app\espai\wordpress\Production::getById($productionId, true);
if ($production === null) {
  \app\espai\wordpress\EspaiPlugin::preventPageCache();
  get_header();
  echo '<div class="espai-content"><p role="status" class="espai-api-error">'
      . 'Der Film kann derzeit nicht geladen werden. Bitte lade die Seite in Kürze erneut.</p></div>';
  get_footer();
  return;
}
$espai_title = $production->title;

$events = \app\espai\wordpress\Event::listForProduction($productionId);
if ($events === null) {
  \app\espai\wordpress\EspaiPlugin::preventPageCache();
}

$espai = app\espai\wordpress\Espai::getInstance();

$allowedMetaFields = ['productionCountry', 'productionYear', 'director', 'starring', 'book', 
    'gretastarks', 'schooltype', 'subjects', 'topics', 'genres', 'triggerWarnings', 'awards',
    'festivals', 'gradeLevel'];
?>

<?php get_header(); ?>

<div class="espai-content espai-production-details">
  <h2><?= $production->title ?></h2>


<div class="grid">
  <div class="lg:col-4 md:col-3 col-12">
    <?php if (!empty($production->attachments['Poster'])) { ?>
      <img class="img-responsive" src="<?= trailingslashit($espai->baseUrl) ?>webservice/attachments/thumbnail/<?= $production->attachments['Poster'][0]->id ?>/datastream" alt="<?= esc_attr($production->attachments['Poster'][0]->caption) ?>" />
      <div class="espai-copyright"><?= $production->attachments['Poster'][0]->copyright ?></div>
    <?php } ?>
  </div>
  <div class="lg:col-8 md:col-9 col-12">
    <?= $production->description ?>
    
    <div class="grid mt-3 mb-3">
      <div class="col-4">
        <div class="font-bold">Altersfreigabe</div>
        <div>FSK <?= $production->rating ?></div>
      </div>
      <div class="col-4">
        <div class="font-bold">Altersempfehlung</div>
        <div><?= $production->recommendedAge ?> Jahre</div>
      </div>
      <div class="col-4">
        <div class="font-bold">Laufzeit</div>
        <div><?= $production->durationInMinutes ?> min.</div>
      </div>
    </div>

    <dl class="espai-production-meta">

      <?php foreach($allowedMetaFields as $key) { ?>
        <?php if (isset($production->metadata[$key])) { ?>
          <?php $meta = $production->metadata[$key]; ?>
          <?php if ($meta['value'] !== null && $meta['value'] !== '' && $meta['value'] !== '[]') { ?>
            <dt><?= $meta['label'] ?></dt>
            <dd>
              <?php
                if ($meta['value'] == "true" || $meta['value'] == "false") {
                  echo $meta['value'] == "true" ? 'ja' : 'nein';
                } else if (str_starts_with($meta['value'], '[')) {
                  echo implode(', ', json_decode($meta['value']));
                } else {
                  echo $meta['value'];
                }
              ?>
            </dd>
          <?php } ?>
        <?php } ?>
      <?php } ?>
    </dl>

    <div>
      <?php
        $attachCategories = ['externe Links', 'Downloads'];
        foreach ($attachCategories as $ac) {
          if (!empty($production->attachments[$ac])) {
            echo '<div class="espai-attlist"><h3>' . $ac . '</h3>';
            echo '<ul>';
            foreach ($production->attachments[$ac] as $a) {
              echo '<li><a href="' .esc_attr($a->location) .'" target="_blank">' . esc_html($a->caption) . '</a></li>';
            }
            echo '</ul>
                </div>';
          }
        }
      ?>
    </div>
  </div>
</div>

<?php if (!empty($production->attachments['Trailer'])) { ?>
  <div class="video-container">
    <?php
            $video_src = $production->attachments['Trailer'][0]->location;
            if (strpos($video_src, "watch") > -1) {
                    $video_src = str_replace("watch?v=", "embed/", $production->attachments['Trailer'][0]->location);
            } elseif (strpos($video_src, "youtu.be") > -1) {
                    $video_src = "https://www.youtube.com/embed" . substr($video_src, 16);
            }
    ?>
    <iframe src="<?= $video_src ?>" title="Video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
  </div>
<?php } ?>

<h2>Hier im Kino</h2>

<?php if ($events === null) { ?>
  <p role="status" class="espai-api-error">Die Vorstellungen können derzeit nicht geladen werden.
    Bitte lade die Seite in Kürze erneut.</p>
<?php } else {
  \app\espai\wordpress\EventListShortcode::render($events, true, false, $highlight_id);
} ?>
</div>
<?php get_footer();
