<?php
use app\espai\wordpress\CheckoutNewsletter;
require_once __DIR__ . '/../newsletter/checkout.php';

nocache_headers();
// A direct visit needs a recorded success. The accepted POST can also render
// this view itself if it could not verify the session before sending to CRM.
$confirmedHere = ($bookingConfirmedInThisRequest ?? false) === true;
if (!$confirmedHere && (empty($_SESSION['espai_booking_success']) || isset($_SESSION['reservation']))) {
  wp_safe_redirect(home_url());
  exit;
}
$newsletterStatus = ($confirmedHere && !empty($newsletterRequested)) ? CheckoutNewsletter::NOT_SENT : ($_SESSION[CheckoutNewsletter::SESSION_KEY]['status'] ?? null);
get_header();
?>

<div class="espai-content">
<h2>Vielen Dank</h2>

<p>Danke für Ihre Buchung. Ihre Anfrage ist eingegangen. Das ist noch keine Buchungsbestätigung.</p>
<p>Das Projektbüro prüft Ihre Anfrage und meldet sich bei Ihnen.</p>

<?php if ($newsletterStatus === CheckoutNewsletter::REQUESTED) { ?>
  <p>Ihre Newsletter-Anmeldung wurde übermittelt. Bitte bestätigen Sie die Anmeldung per E-Mail, falls Ihre Adresse noch nicht bestätigt ist.</p>
<?php } elseif ($newsletterStatus === CheckoutNewsletter::NOT_SENT) { ?>
  <p role="status">Ihre Buchung ist eingegangen. Ihre Newsletter-Anmeldung konnte jedoch nicht übermittelt werden. Sie können sich unabhängig von Ihrer Buchung über das Newsletter-Formular anmelden.</p>
<?php } elseif ($newsletterStatus === CheckoutNewsletter::UNCONFIRMED) { ?>
  <p role="status">Ihre Buchung ist eingegangen. Der Status Ihrer Newsletter-Anmeldung konnte nicht eindeutig bestätigt werden. Bitte prüfen Sie Ihr E-Mail-Postfach. Eine erneute Buchung ist nicht erforderlich.</p>
<?php } ?>

</div>
<?php get_footer(); ?>
