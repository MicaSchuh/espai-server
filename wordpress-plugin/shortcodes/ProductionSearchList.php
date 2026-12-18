<?php

namespace app\espai\wordpress;

class ProductionSearchList {

  public static function init() {
    add_shortcode('espaiproductionsearch', array(get_called_class(), 'do_shortcode'));
  }

  public static function do_shortcode($args) {

    if (is_admin()) {
      return;
    }
    
    $espai = Espai::getInstance();
    $searchQuery = new EventSearchQuery();
    
    $filter_params = [];
    foreach ($_GET as $name => $value) {
      $filter_params[$name] = $value;
    }
    
    // shortcode args are lowercase, properties are camel case
    foreach ($args as $akey => $avalue) {
      foreach ($searchQuery as $qkey => $qvalue) {
        if (strcasecmp($qkey, $akey) == 0) {
          if (is_numeric($avalue)) {
            $searchQuery->$qkey = (int) $avalue;
          } else {
            $searchQuery->$qkey = $avalue;
          }
          
          break;
        }
      }
      
      if (str_starts_with($akey, "f_")) {
        $filter_params[$akey] = $avalue;
      }
    }
    
    $searchQuery->season = $espai->seasonId;
    foreach ($filter_params as $name => $value) {
      if (str_starts_with($name, "f_") && $value != NULL) {
        $facet = new SearchFacet();
        $facet->name = substr($name, 2);
        $facet->selected = $value;
        $searchQuery->facets[] = $facet;
      } else if (str_starts_with($name, "s_")) {
        
        if (is_numeric($value['selectedMin']) || is_numeric($value['selectedMax'])) {
          $stat = new SearchStat();
          $stat->name = substr($name, 2);
          $stat->selectedMin = is_numeric($value['selectedMin']) ? intval($value['selectedMin']) : NULL;
          $stat->selectedMax = is_numeric($value['selectedMax']) ? intval($value['selectedMax']) : NULL;
          $searchQuery->stats[] = $stat;
        }
        
      } else if ($name === "q_keyword") {
         $searchQuery->keyword = $value;
      }
    }

    $groupedResult = GroupedProductionResult::search($searchQuery);
    
    ob_start();
    self::render($groupedResult);
    return ob_get_clean();
  }
  
  public static function render($groupedResult) {
    
    $espai = Espai::getInstance();

    $selectedFilters = ['recommendedAge_i', 'gretastarks_b', 'seats_available_Sitzplatz_i',
        'city_s', 'version_s', 'seats_available_Rollstuhlplatz_i', 'city_s', 'subjects_ss', 
        'gradeLevel_s', 'topics_ss', 'schooltype_ss']; ?>

<div class="espai-content espai-production-search">
  <a id="searchResult"></a>
  <div class="grid">
    <div class="col-12 md:col-4 lg:col-3">
      <div class="text-right">
        <button type="button" class="espai-production-filter-button">filtern</button>
      </div>
      
      <form method="GET" action="#searchResult" class="espai-production-search-filters">
        <div class="text-right">
          <button type="button" class="espai-production-filter-button">schließen</button>
        </div>
        
        <div class="field">
          <label for="keyword">Suchwort</label>
          <input type="text" id="keyword" name="q_keyword" value="<?= isset($_GET['q_keyword']) ? esc_attr($_GET['q_keyword']) : '' ?>" />
        </div>

        <?php foreach ($groupedResult->searchQuery->stats as $stat) { ?>
          <?php if (in_array($stat->name, $selectedFilters)) { ?>
            <fieldset class="espai-filter-stat">
              <legend><?= esc_html($stat->label) ?></legend>
              <input type="number" 
                     name="s_<?= $stat->name ?>[selectedMin]"
                     value="<?= isset($stat->selectedMin) ? $stat->selectedMin : '' ?>"
                     min="0"
                     max="<?= isset($stat->max) ? $stat->max : '' ?>"
                     placeholder="0" />
              -
              <input type="number" 
                     name="s_<?= $stat->name ?>[selectedMax]"
                     value="<?= isset($stat->selectedMax) ? $stat->selectedMax : '' ?>"
                     min="0"
                     max="<?= isset($stat->max) ? $stat->max : '' ?>"
                     placeholder="<?= isset($stat->max) ? $stat->max : '' ?>" />
            </fieldset>
          <?php } ?>
        <?php } ?>

        <?php foreach ($groupedResult->searchQuery->facets as $facet) { ?>
          <?php if (in_array($facet->name, $selectedFilters)) { ?>
            <?php if ($facet->fieldType === 'BOOLEAN') { ?>
              <div class="espai-filter-facet mb-4">
                <ul>              
                  <li>
                    <input type="checkbox"
                           id="<?= $facet->name ?>"
                           name="f_<?= $facet->name ?>[]"
                           value="true"
                           <?= in_array('true', $facet->selected) ? 'checked' : '' ?> />
                    <label for="<?= $facet->name ?>"><?= $facet->label ?></label>
                  </li>
                </ul>
              </div>
            <?php } else { ?>
              <fieldset class="espai-filter-facet">
                <legend><?= esc_html($facet->label) ?></legend>
                <ul>
                  <?php foreach ($facet->available as $idx => $fv) { ?>
                    <li>
                      <input type="checkbox"
                             id="<?= $facet->name ?>_<?= $idx ?>"
                             name="f_<?= $facet->name ?>[]"
                             value="<?= esc_attr($fv->name) ?>"
                             <?= in_array($fv->name, $facet->selected) ? 'checked' : '' ?> />
                      <label for="<?= $facet->name ?>_<?= $idx ?>">
                        <?= esc_html($fv->name) ?>
                      </label>
                    </li>
                  <?php } ?>
                </ul>
              </fieldset>
            <?php } ?>
          <?php } ?>
        <?php } ?>

        <button type="submit">filtern</button>
      </form>
    </div>
    <div class="col-12 md:col-8 lg:col-9">
      <?php if (empty($groupedResult->items)) { ?>
        <p class="empty">Keine Veranstaltungen gefunden.</p>
      <?php } else { ?>
        <?php foreach ($groupedResult->items as $g) { ?>
          <div class="espai-production-search-result">
            <div class="grid">
              <div class="col-3 md:col-2">
                <a href="<?= trailingslashit(get_home_url()) ?>filme/<?= \app\espai\wordpress\EspaiPlugin::slugify($g->production->title) . '-' . $g->production->id ?>">
                  <img src="<?= trailingslashit($espai->baseUrl) . 'webservice/attachments/first/fit/production/' . $g->production->id . '/poster/480/640' ?>"
                       alt="Poster <?= esc_attr($g->production->title) ?>" />
                </a>
              </div>
              <div class="col-9 md:col-10">
                <h2>
                  <a href="<?= trailingslashit(get_home_url()) ?>filme/<?= \app\espai\wordpress\EspaiPlugin::slugify($g->production->title) . '-' . $g->production->id ?>">
                    <?= esc_html($g->production->title) ?>
                  </a>
                </h2>

                <p><?= self::get_short_description($g->production) ?></p>

                <div>
                  <strong>läuft hier:</strong>
                  <?php if (!empty($_GET['f_city_s'])) { ?>
                    <?php foreach ($g->venues as $venue) { ?>
                      <a href="<?= trailingslashit(get_home_url()) ?>filme/<?= \app\espai\wordpress\EspaiPlugin::slugify($g->production->title) . '-' . $g->production->id ?>?venue=<?= urlencode($venue->slug) ?>"
                         class="espai-production-city">
                        <?= esc_html($venue->name) ?>
                      </a>
                    <?php } ?>
                  <?php } else { ?>
                    <?php foreach ($g->cities as $city) { ?>
                      <a href="<?= trailingslashit(get_home_url()) ?>filme/<?= \app\espai\wordpress\EspaiPlugin::slugify($g->production->title) . '-' . $g->production->id ?>?city=<?= urlencode($city) ?>"
                         class="espai-production-city">
                        <?= esc_html($city) ?>
                      </a>
                    <?php } ?>
                  <?php } ?>
                </div> 
              </div>
            </div>
          </div>
        <?php } ?>
      <?php } ?>
    </div>
  </div>
</div>
<script type="text/javascript">
  document.querySelectorAll('.espai-production-filter-button').forEach((button) => {
    button.addEventListener('click', () => {
      document.querySelector('.espai-production-search-filters')
              .classList.toggle('espai-production-search-filters-open');
    });
  });
</script>
    
  <?php }
  
  static function get_short_description($production) {
    
    $templates = [
        1 => "{productionCountry}, {productionYear}, Altersempfehlung: {recommendedAge} Jahre",
        2 => "{subtitle}"
    ];
    
    $result = $templates[$production->productionType->id];
    
    foreach ($production->metadata as $key => $value) {
      
      $replacement = $value['value'];
      if (is_array($value['value'])) {
        $replacement = explode(", ", $value['value']);
      }
      
      $result = str_replace('{' . $key . '}', $replacement, $result);
    }
    
    foreach ($production as $key => $value) {
      if (is_string($value) || is_numeric($value)) {
        $result = str_replace('{' . $key . '}', $value, $result);
      } 
    }
    
    return $result;
  }

}