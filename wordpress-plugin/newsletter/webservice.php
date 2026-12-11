<?php

namespace app\espai\wordpress;

/**
 * REST-Endpunkt: POST /wp-json/civi/v1/signup
 *
 * Erwartete Felder (FormData):
 *   name, email          – Eingaben des Besuchers
 *   groupid              – aus dem Shortcode
 *   _civi_nonce          – Nonce über die groupid (verhindert, dass jemand
 *                          beliebige Gruppen einträgt)
 *   civi_website         – Honeypot, muss leer sein
 *
 * Hinweis: Das Nonce-Feld darf NICHT "_wpnonce" heißen, sonst wertet die
 * REST-API es als ihre eigene "wp_rest"-Nonce.
 */
class CiviSignupEndpoint {

  const API_NAMESPACE = 'espai/v1';
  const ROUTE         = '/signup';
  const FIELDS        = ['geschlecht', 'vorname', 'nachname', 'e_mail', 'schulform', 'telefon', 'ort'];
  const REQIURED_FIELDS = ['geschlecht', 'vorname', 'nachname', 'e_mail', 'schulform'];

  public static function init() {
    add_action('rest_api_init', array(get_called_class(), 'register'));
  }

  public static function url() {
    return rest_url(self::API_NAMESPACE . self::ROUTE);
  }

  /**
   * Nonce-Aktion, die die groupid fest an das Formular bindet.
   */
  public static function nonceAction($groupId) {
    return 'civi_signup|' . (int) $groupId;
  }

  public static function register() {
    register_rest_route(self::API_NAMESPACE, self::ROUTE, [
      'methods'             => \WP_REST_Server::CREATABLE, // POST
      'callback'            => array(get_called_class(), 'handle'),
      'permission_callback' => '__return_true',
    ]);
  }

  public static function handle(\WP_REST_Request $request) {

    $body_params = $request->get_body_params();
    
    $groupId = (int) $body_params['groupid'];
    $nonce   = (string) $body_params['_civi_nonce'];

    if ($groupId <= 0 || !wp_verify_nonce($nonce, self::nonceAction($groupId))) {
      return self::error('Das Formular ist abgelaufen. Bitte laden Sie die Seite neu.', 403);
    }

    // Honeypot ausgefüllt -> vermutlich Bot: Erfolg vortäuschen, nichts senden
    if ((string) $body_params['civi_website'] !== '') {
      return new \WP_REST_Response(['success' => true], 200);
    }
    
    $subscriber = [
        'newsletter' => (String) $groupId
    ];
    foreach (self::FIELDS as $f) {
      if (isset($body_params[$f])) {
        $subscriber[$f] = sanitize_text_field((string) $body_params[$f]);  
      }
    }
    
    $errors = [];
    foreach (self::REQIURED_FIELDS as $f) {
      if (!isset($subscriber[$f]) || $subscriber[$f] == '') {
        $errors[] = $f;
      }
    }

    if (!empty($errors)) {
      return self::error(json_encode($errors), 400);
    }

    $client = CiviCrmClient::fromConfig();
    if (is_wp_error($client)) {
      error_log('civi_signup: ' . $client->get_error_message());
      return self::error(null, 500);
    }

    $result = $client->subscribeNewsletter($subscriber);

    if (is_wp_error($result)) {
      error_log('civi_signup: ' . $result->get_error_message());
      return self::error(null, 502);
    }

    return new \WP_REST_Response(['success' => true], 200);
  }

  /**
   * Einheitliche Fehlerantwort. Ohne $message zeigt das JavaScript
   * die allgemeine Fehlermeldung aus dem Shortcode an.
   */
  private static function error($message, $status) {
    $body = ['success' => false];
    if ($message !== null) {
      $body['message'] = $message;
    }
    return new \WP_REST_Response($body, $status);
  }
}