<?php

namespace app\espai\wordpress;

class InitialProductionFilter {
  
  public static function init() {
    add_shortcode('espaiinitialproductionfilter', array(get_called_class(), 'do_shortcode'));
  }
  
  public static function do_shortcode($args) {

    if (is_admin() || !is_string($args['facets']) || !is_string($args['resultpage'])) {
      return;
    }

    $facets = GroupedProductionResult::getFacets();
    $selectedFacets = explode(',', $args['facets']);
    $facetsToRender = [];
    foreach ($facets as $f) {
      if (in_array($f->name, $selectedFacets)) {
        $facetsToRender[] = $f;
      }
    }
    ob_start();
    self::render($args['resultpage'], $facetsToRender);
    return ob_get_clean();
  }
   
  public static function render($resultPage, $facets) {
    ?>
      <form action="<?= esc_attr($resultPage) ?>" method="GET" class="espai-initial-production-filter">
        <?php foreach ($facets as $f) { ?>
          <label for="<?= esc_attr($f->name) ?>"><?= esc_attr($f->label) ?></label>
          <select id="<?= esc_attr($f->name) ?>" name="f_<?= esc_attr($f->name) ?>[]">
            <?php foreach ($f->available as $option) { ?>
              <option><?= esc_html($option->name) ?></option>
            <?php } ?>
          </select>
        <?php } ?>
        <div class="mt-5">
          <button type="submit">Passende Filme anzeigen</button>
        </div>
      </form>
    <?php
  }
}

