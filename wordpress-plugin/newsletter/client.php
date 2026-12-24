<?php

namespace app\espai\wordpress;

/**
 * Schlanker Client für die CiviCRM-REST-API (APIv3) auf einem entfernten Server.
 *
 * Konfiguration in wp-config.php:
 *   define('CIVICRM_REST_URL', 'https://crm.example.org/wp-json/civicrm/v3/rest'); // CiviCRM auf WordPress
 *   // oder: 'https://crm.example.org/civicrm/ajax/rest'                          // Drupal/Backdrop/Standalone
 *   define('CIVICRM_SITE_KEY', '...');
 *   define('CIVICRM_API_KEY',  '...');
 */
class CiviCrmClient {

  /** Technischer Name des FormProcessors für die Newsletter-Anmeldung */
  const NEWSLETTER_PROCESSOR = 'newsletter_anmeldung';

  private $url;
  private $siteKey;
  private $apiKey;
  private $timeout;

  public function __construct($url, $siteKey, $apiKey, $timeout = 15) {
    $this->url     = $url;
    $this->siteKey = $siteKey;
    $this->apiKey  = $apiKey;
    $this->timeout = $timeout;
  }

  /**
   * Erzeugt einen Client aus den Konstanten in wp-config.php.
   *
   * @return self|\WP_Error
   */
  public static function fromConfig() {
    if (!defined('CIVICRM_REST_URL') || !defined('CIVICRM_SITE_KEY') || !defined('CIVICRM_API_KEY')) {
      return new \WP_Error('civicrm_config', 'CIVICRM_REST_URL, CIVICRM_SITE_KEY oder CIVICRM_API_KEY fehlt in wp-config.php');
    }
    return new self(CIVICRM_REST_URL, CIVICRM_SITE_KEY, CIVICRM_API_KEY);
  }

  /**
   * Trägt einen Kontakt über den Newsletter-FormProcessor in eine Gruppe ein.
   *
   * @return array|\WP_Error
   */
  public function subscribeNewsletter($subscriber, $singleAttempt = false) {
    return $this->formProcessor(self::NEWSLETTER_PROCESSOR, $subscriber, $singleAttempt);
  }

  /**
   * Ruft einen FormProcessor auf.
   *
   * @return array|\WP_Error
   */
  public function formProcessor($name, array $params, $singleAttempt = false) {
    return $this->call('FormProcessor', $name, $params, $singleAttempt);
  }

  /**
   * Allgemeiner APIv3-Aufruf.
   *
   * @return array|\WP_Error  Die dekodierte Antwort von CiviCRM oder ein Fehler.
   */
  public function call($entity, $action, array $params = [], $singleAttempt = false) {

    $request = [
      'timeout' => $this->timeout,
      'headers' => [
          'X-Requested-With' => 'XMLHttpRequest',
          'Content-Type'=> 'application/x-www-form-urlencoded'
          ],
      'body'    => [
        'entity'  => $entity,
        'action'  => $action,
        'key'     => $this->siteKey,
        'api_key' => $this->apiKey,
        'json'    => json_encode($params),
      ],
    ];
    if ($singleAttempt) {
      $request['redirection'] = 0;
    }
    $response = wp_remote_post($this->url, $request);

    if (is_wp_error($response)) {
      return $response;
    }

    $code = wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true);

    if ($code !== 200 || !is_array($data)) {
      return new \WP_Error('civicrm_http', 'Unerwartete Antwort von CiviCRM (HTTP ' . $code . ')');
    }

    if (!empty($data['is_error'])) {
      return new \WP_Error('civicrm_api', isset($data['error_message']) ? $data['error_message'] : 'Unbekannter CiviCRM-Fehler');
    }

    return $data;
  }
}