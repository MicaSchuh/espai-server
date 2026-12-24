<?php
namespace app\espai\wordpress;

// avoid script kiddies
defined( 'ABSPATH' ) or die( 'Sorry, please don\'t try this.' );


/**
 * API client for doing REST requests.
 */
class HttpClient {

  private const CATALOG_TIMEOUT = 8;

  private static $_instance = null;

  public static function getInstance($baseUrl, $apiKey) {
    if (null === self::$_instance) {
      self::$_instance = new self($baseUrl, $apiKey);
    }

    return self::$_instance;
  }

  private $baseUrl;
  private $apiKey;

  private $cache = array();

  /**
   * Init the Client.
   *
   * @param string $baseUrl the API's base URL
   * @param type $apiKey the API key to authenticate requests
   */
  private function __construct($baseUrl, $apiKey) {

    // make sure base URL ends with a slash
    if (substr($baseUrl, strlen($baseUrl) - 1) != "/") {
      $baseUrl = $baseUrl . "/";
    }
    $this->baseUrl = $baseUrl;
    $this->apiKey = $apiKey;
  }

  /**
   * Do a GET request.
   *
   * @param string $url the URL relative to the base URL
   * @param array() $params the query params
   * @return Object the deserialized response
   */
  public function GET($url, $params = []) {
    return $this->getRequest($url, $params)['data'];
  }

  public function getJson($url, $params = []) {
    return self::successfulData($this->getRequest($url, $params, self::CATALOG_TIMEOUT));
  }

  private function getRequest($url, $params, $timeout = 0) {
    $requestUrl = $this->getRequestUrl($url);

    if ($params) {
      $requestUrl .= (strpos($requestUrl, '?') === false ? '?' : '&') . http_build_query($params, '', '&');
    }

    if (!array_key_exists($requestUrl, $this->cache)) {
      $this->cache[$requestUrl] = $this->request($requestUrl, [
          CURLOPT_HTTPHEADER => [
              'Accept: application/json',
              'Authorization: Bearer ' . $this->apiKey,
          ],
          CURLOPT_RETURNTRANSFER => true,
      ], $timeout);
    }
    return $this->cache[$requestUrl];
  }

  /**
   * Do a POST request.
   *
   * @param string $url the URL relative to the base URL
   * @param Object $payload the object to send
   * @return Object the deserialized response
   */
  public function POST($url, $payload = NULL) {
    return $this->postRequest($url, $payload)['data'];
  }

  public function postJson($url, $payload, $timeout = self::CATALOG_TIMEOUT) {
    return self::successfulData($this->postRequest($url, $payload, $timeout));
  }

  /**
   * POST for the booking workflow: transport, HTTP and JSON status are
   * separate from the decoded value. Never retries a request.
   */
  public function POSTWithStatus($url, $payload = NULL) {
    return $this->postRequest($url, $payload, 45);
  }

  private function postRequest($url, $payload, $timeout = 0) {
    $options = $this->postOptions($payload);
    return $options === null ? self::requestResult()
        : $this->request($this->getRequestUrl($url), $options, $timeout);
  }

  private function postOptions($payload) {
    $header = [
        'Accept: application/json',
        'Authorization: Bearer ' . $this->apiKey,
        'Content-Type: application/json',
    ];
    $options = [
        CURLOPT_HTTPHEADER => $header,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
    ];
    if ($payload != NULL) {
      $encodedPayload = json_encode($payload, JSON_PRETTY_PRINT);
      if ($encodedPayload === false) {
        return null;
      }
      $options[CURLOPT_POSTFIELDS] = $encodedPayload;
    }
    return $options;
  }

  /** Start exactly one read-only film search. Null means nothing was dispatched. */
  public function beginSearchPost($url, $payload, $timeout) {
    if (!function_exists('curl_multi_init') || $timeout !== 5
        || !preg_match('~^/webservice/season/[0-9]+/productions/search$~D', $url)) {
      return null;
    }
    $options = $this->postOptions($payload);
    if (!isset($options[CURLOPT_POSTFIELDS])) {
      return null;
    }
    $input = json_encode([$this->getRequestUrl($url), $this->apiKey, $options[CURLOPT_POSTFIELDS], $timeout]);
    $reader = is_string($input) ? self::startReader($input) : null;
    if ($reader !== null) {
      return $reader;
    }

    // Nothing was handed off. Let WordPress send the real page head before
    // blocking on the search. Keep failures too, so the shortcode never retries.
    return function ($finish = false) use ($url, $options, $timeout) {
      static $result;
      if (!$finish) {
        return null;
      }
      $result ??= $this->request($this->getRequestUrl($url), $options, $timeout);
      return self::successfulData($result);
    };
  }

  private static function startReader($input) {
    if (DIRECTORY_SEPARATOR !== '/' || !function_exists('proc_open') || !function_exists('proc_close')
        || !function_exists('proc_terminate') || !function_exists('stream_select')) {
      return null;
    }
    $process = null;
    $pipes = [];
    $handedOff = false;
    $keep = false;
    $answer = null;
    try {
      // Only a server PHP binary, never a shell, PATH lookup or request-supplied path.
      $cli = null;
      foreach ([PHP_BINDIR . '/php', dirname(PHP_BINARY) . '/php'] as $candidate) {
        $path = @realpath($candidate);
        if ($path && is_file($path) && is_executable($path)
            && ($path === PHP_BINARY || (!is_writable($path) && !is_writable(dirname($path))))) {
          $cli = $path;
          break;
        }
      }
      if (!$cli) {
        return null;
      }
      $command = [$cli];
      if ($ini = php_ini_loaded_file()) {
        array_push($command, '-c', $ini);
      }
      array_push($command, '-d', 'display_errors=0', '-d', 'log_errors=0',
          '-d', 'auto_prepend_file=', '-d', 'auto_append_file=', '-d', 'output_buffering=0',
          '-d', 'register_argc_argv=1',
          __DIR__ . '/SearchTransfer.php', '--espai-search');
      $process = @proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes);
      if (!$process || !self::readable($pipes[1], 0, 250000) || fgets($pipes[1], 7) !== "ready\n") {
        return null;
      }
      $handedOff = true;
      if (@fwrite($pipes[0], $input) !== strlen($input)) {
        return static fn() => null;
      }
      fclose($pipes[0]);
      // Preserve the short dispatch window. A late acknowledgement is read
      // along with the reply, never interpreted as permission for a retry.
      $buffer = self::readable($pipes[1], 0, 75000) ? fread($pipes[1], 1) : '';
      $reader = static function ($finish = false) use (&$process, $pipes, &$buffer, &$answer) {
        if (!$process) {
          return $answer;
        }
        try {
          if (!$finish && !self::readable($pipes[1], 0, 0)) {
            return null;
          }
          while (!feof($pipes[1])) {
            if (!self::readable($pipes[1], 5, 0)) {
              self::stopReader($process, $pipes);
              return null;
            }
            $chunk = fread($pipes[1], 16384);
            if ($chunk === false) {
              self::stopReader($process, $pipes);
              return null;
            }
            $buffer .= $chunk;
            if (!$finish && $buffer === 'S') {
              return null;
            }
          }
          fclose($pipes[1]);
          $code = proc_close($process);
          $process = null;
          $frame = explode("\n", $buffer, 2);
          $buffer = '';
          if ($code === 0 && count($frame) === 2 && $frame[0] === 'S' . strlen($frame[1])) {
            $answer = json_decode($frame[1]);
          }
          return $answer;
        } catch (\Throwable $exception) {
          self::stopReader($process, $pipes);
          return null;
        }
      };
      $keep = true;
      return $reader;
    } catch (\Throwable $exception) {
      return $handedOff ? static fn() => null : null;
    } finally {
      if (!$keep) {
        self::stopReader($process, $pipes);
      }
    }
  }

  private static function readable($stream, $seconds, $micros) {
    $read = [$stream];
    $write = $except = null;
    return @stream_select($read, $write, $except, $seconds, $micros) === 1;
  }

  private static function stopReader(&$process, $pipes) {
    if (is_resource($process)) {
      @proc_terminate($process, 9);
      foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
          fclose($pipe);
        }
      }
      proc_close($process);
    }
    $process = null;
  }


  private static function requestResult() {
    return [
        'attempted' => false,
        'transportOk' => false,
        'httpStatus' => 0,
        'jsonValid' => false,
        'data' => null,
    ];
  }

  private static function successfulData($result) {
    if ($result['transportOk'] && $result['jsonValid']
        && $result['httpStatus'] >= 200 && $result['httpStatus'] < 300) {
      return $result['data'];
    }
    return null;
  }

  private static function withTimeout($options, $timeout) {
    if ($timeout > 0) {
      $options[CURLOPT_CONNECTTIMEOUT] = min(10, $timeout);
      $options[CURLOPT_TIMEOUT] = $timeout;
      $options[CURLOPT_FOLLOWLOCATION] = false;
    }
    return $options;
  }

  private function request($url, $options, $timeout) {
    $result = self::requestResult();
    $options = self::withTimeout($options, $timeout);

    $request = null;
    try {
      $request = curl_init($url);
      if ($request === false || !curl_setopt_array($request, $options)) {
        return $result;
      }
      // From this point onward an interrupted request might have reached
      // the server, even if the client never receives its response.
      $result['attempted'] = true;
      $response = curl_exec($request);
      $result['httpStatus'] = (int) curl_getinfo($request, CURLINFO_HTTP_CODE);
      if (!is_string($response) || curl_errno($request) !== 0) {
        return $result;
      }
      $result['transportOk'] = true;
      $result['data'] = json_decode($response);
      $result['jsonValid'] = json_last_error() === JSON_ERROR_NONE;
    } catch (\Throwable $exception) {
      // A caller can distinguish failure before and after the send attempt.
      // Never expose headers, tokens or booking data in an error message.
    } finally {
      if ($request !== null && $request !== false) {
        curl_close($request);
      }
    }

    return $result;
  }

  /**
   * Combines base URL with the given URL.
   *
   * @param string $path the URL relative to the base URL
   * @return string the full URL
   */
  private function getRequestUrl($path) {
    return HttpClient::combineUrl($this->baseUrl, $path);
  }

  /**
   * Combines base URL and path to a full URL.
   *
   * @param string $baseUrl the base URL
   * @param string $path a path relative to the base URL
   * @return string the combined URL
   */
  public static function combineUrl($baseUrl, $path) {
    if (substr($baseUrl, strlen($baseUrl) - 1) != "/") {
      $baseUrl = $baseUrl . "/";
    }

    if (substr($path, 0, 1) == "/") {
      $path = substr($path, 1);
    }
    return $baseUrl . $path;
  }

}
