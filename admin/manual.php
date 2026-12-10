<?php
require __DIR__ . '/_layout.php';
require_admin();

$site = e(setting('hospital_name'));
$fee = (int)setting('online_channel_price');
$loyal = (int)setting('loyalty_pct');
admin_header('User manual', 'manual');
?>
<div class="manual">
<p class="muted">How to use every part of the <?= $site ?> website and admin panel. Use your browser's Print button to print it or save it as a PDF.</p>

<nav class="panel manual__toc" aria-label="Contents">
  <h2>Contents</h2>
  <ol>
    <li><a href="#start">First steps and signing in</a></li>
    <li><a href="#roles">Who can do what (roles)</a></li>
    <li><a href="#reception">Reception: patients, bookings and invoices</a></li>
    <li><a href="#invoices">Invoices, payments, loyalty discount and printing</a></li>
    <li><a href="#lab">Laboratory: test prices, lab bills and reports</a></li>
    <li><a href="#doctors">Doctors, sessions and leave</a></li>
    <li><a href="#appointments">Appointments and the dashboard</a></li>
    <li><a href="#portal">Doctor portal (for doctors)</a></li>
    <li><a href="#website">Changing the website</a></li>
    <li><a href="#settings">Hospital settings, SMS and staff accounts</a></li>
    <li><a href="#patients">What patients can do on the website</a></li>
    <li><a href="#day">End of day</a></li>
    <li><a href="#help">Problems and safety</a></li>
  </ol>
</nav>

<section class="panel" id="start">
  <h2>1. First steps and signing in</h2>
  <ul>
    <li><strong>Staff sign in</strong> at <code><?= e(base_url('admin/')) ?></code> with the username and password the main admin gave you.</li>
    <li><strong>Doctors sign in</strong> separately at <code><?= e(base_url('portal/')) ?></code>.</li>
    <li>Every password box has a <strong>Show</strong> button. Tap it to see what you typed, and tap <strong>Hide</strong> to cover it again. Check that nobody is looking at your screen first.</li>
    <li>After 5 wrong passwords, sign-in is blocked for 15 minutes. If you forgot your password, ask the main admin to set a new one.</li>
    <li>When you change your password in <a href="account.php">My account</a>, every other device signed in to your account is signed out.</li>
    <li>On a phone, open the menu with the <strong>Menu</strong> button at the top.</li>
    <li>Always <strong>Sign out</strong> on a shared computer when you leave the desk.</li>
  </ul>
  <h3>The very first time (main admin only)</h3>
  <ol>
    <li>Open <code><?= e(base_url('admin/')) ?></code>. While no account exists, it shows <em>Create the main admin account</em>.</li>
    <li>Enter your name, a username and a strong password (at least 8 characters, ideally 12 or more).</li>
    <li>This page works only once. After that, the main admin adds everyone else in <a href="account.php">Staff accounts</a>.</li>
  </ol>
</section>

<section class="panel" id="roles">
  <h2>2. Who can do what (roles)</h2>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Role</th><th>What they can open</th></tr></thead>
    <tbody>
      <tr><td><strong>Main admin</strong></td><td>Everything: staff accounts, doctor logins, hospital settings, SMS, translations, the website and all front-desk and lab pages.</td></tr>
      <tr><td><strong>Development team</strong></td><td>The same as the main admin. Only they can manage other development team accounts.</td></tr>
      <tr><td><strong>Reception</strong></td><td>Reception, patient profiles, invoices, doctor's slips, appointments, lab orders &amp; bills, day summary and their own account.</td></tr>
      <tr><td><strong>Lab &amp; nurses</strong></td><td>Lab orders &amp; bills, lab test prices, lab reports and their own account.</td></tr>
      <tr><td><strong>Staff</strong></td><td>Day-to-day work (appointments, doctors, website pages), but not settings, SMS, staff accounts or doctor logins.</td></tr>
    </tbody>
  </table></div>
  <p>The menu shows each person only the pages their role can open.</p>
</section>

<section class="panel" id="reception">
  <h2>3. Reception: patients, bookings and invoices</h2>
  <p>Open <a href="reception.php">Front desk → Reception</a>. It has two tabs: <strong>Find a patient</strong> and <strong>New patient</strong>.</p>
  <h3>New patient (no search needed)</h3>
  <ol>
    <li>Open the <a href="walkin.php"><strong>New patient</strong></a> tab (also in the menu under Front desk).</li>
    <li>Choose the date (today unless you change it) and the doctor. Fill in the name, mobile number, age, gender and NIC, and what it is about.</li>
    <li>To charge a different doctor fee, type it in <strong>Doctor fee (Rs.)</strong>. Leave it empty for the doctor's usual fee (shown under the box).</li>
    <li>Under <strong>Payment</strong>, choose <em>Not paid yet</em>, <em>Paid in full · Cash</em> or <em>Paid in full · Online / bank transfer</em>.</li>
    <li>Press <strong>Book and make invoice</strong>. The patient is registered, gets a number, and the invoice opens with <strong>Print invoice</strong> and <strong>Doctor slip</strong>. If the mobile number is already registered, the booking goes on that patient.</li>
    <li>The bottom of the tab lists the patients booked at the desk today, with their print buttons.</li>
  </ol>
  <h3>When the doctor has no session that day</h3>
  <ol>
    <li>In <em>Doctor and session</em>, scroll to <strong>Extra session</strong> and pick the doctor.</li>
    <li>Give the <strong>Extra session time</strong> (when the doctor will see the patient) and book as usual.</li>
    <li>A one-day session is made for that doctor, date and time. The next patient for the same doctor and time joins it and gets the next number. It is shown only to staff; the website timetable does not change.</li>
    <li>A doctor on leave that day cannot be booked.</li>
  </ol>
  <h3>Find a patient</h3>
  <ol>
    <li>Type the patient's <strong>mobile number</strong>, name or patient number and search.</li>
    <li>A registered patient shows with their details, last visits and invoices. Open the name to see the full <strong>patient profile</strong>.</li>
    <li>If nobody is found, it says <strong>Not registered yet</strong>. To channel them now, go straight to <strong>Book an appointment</strong> below: the patient is registered with the booking. (<em>Only register them</em> registers without a booking.)</li>
  </ol>
  <h3>Book an appointment at the desk (walk-in or phone)</h3>
  <ol>
    <li>On the patient, under <strong>Book an appointment</strong>, choose the date and press <strong>Show sessions</strong>.</li>
    <li>Pick the doctor and session, fill in or check the name, mobile number, age and gender, and add a note if needed. A new patient is registered from these details.</li>
    <li>Under <strong>Payment</strong>, choose <em>Not paid yet</em>, <em>Paid in full · Cash</em> or <em>Paid in full · Online / bank transfer</em>. A loyalty customer has the <em>Loyalty discount</em> ticked already.</li>
    <li>Press <strong>Book and make invoice</strong>. The patient gets the next number, the channelling invoice is made and opens, marked Paid or Unpaid. A bill not paid yet is paid later on the same invoice (Record payment).</li>
    <li>Print the invoice and the <strong>doctor's slip</strong> (A5). The slip has the patient, age, doctor, date and number, with space for the doctor to write the medicine.</li>
  </ol>
  <h3>Change a price on an invoice</h3>
  <ol>
    <li>Open the invoice (press its number).</li>
    <li>Under <strong>Change prices</strong>, type the new doctor fee, hospital charge or test price and press <strong>Save prices</strong>. The total and the amount due update.</li>
    <li>If the invoice is already paid and the new total is lower, take the payment back first (Payments → Take back), change the price, then record the payment again.</li>
    <li>A doctor's usual fee for every booking is changed in Doctors &amp; sessions (main admin).</li>
  </ol>
  <h3>Today's patients</h3>
  <p>The bottom of the Reception page lists everyone booked for today, with their doctor and invoice, so you can open, print or take payment quickly.</p>
  <h3>Online bookings</h3>
  <p>Patients who book on the website appear in the same lists. When they arrive, find them by mobile number and take payment on their invoice.</p>
</section>

<section class="panel" id="invoices">
  <h2>4. Invoices, payments, loyalty discount and printing</h2>
  <ul>
    <li>There are two kinds of invoice: <strong>channelling</strong> (made with each appointment) and <strong>lab</strong> (made from the lab tests). They are always printed separately.</li>
    <li><?php if ($fee > 0): ?>Online channelling is <strong>Rs. <?= number_format($fee) ?></strong>, and it covers the consultation and the medicine.<?php else: ?>The channelling amount is the doctor's fee plus the hospital charge (or the online channelling price, if one is set in Hospital settings).<?php endif; ?> Patients pay at the counter, in <strong>cash or by online transfer</strong>.</li>
    <li><strong>Record payment:</strong> on the invoice, enter the amount, choose <em>Cash</em> or <em>Online</em> and press <em>Record payment</em>. Part payments are allowed; the amount still due shows on the invoice and on the patient's profile.</li>
    <li><strong>Take back</strong> removes a payment that was entered by mistake.</li>
    <li><strong>Loyalty discount:</strong> tick <em>Loyalty discount</em> and press <em>Update invoice</em> to give registered patients <?= $loyal > 0 ? $loyal . '%' : 'the loyalty' ?> off. The totals are worked out again automatically.</li>
    <li><strong>Cancel this invoice</strong> if the visit did not happen. Cancelled invoices stay in the records but are not counted.</li>
    <li><strong>Printing:</strong> press Print. Invoices and slips print on <strong>A5</strong> with the print time. They say <em>"Issued by"</em> your name. You can change that name next to the Print button, or for good in <a href="account.php">My account → Name on printouts</a>.</li>
  </ul>
</section>

<section class="panel" id="lab">
  <h2>5. Laboratory: test prices, lab bills and reports</h2>
  <h3>Set the test prices (lab or main admin)</h3>
  <p>In <a href="lab_tests.php">Laboratory → Lab test prices</a>, add each test with its name and price. Each name can be in the list only once. A new price is used for new bills; bills already made keep the price they had, even if a test is removed.</p>
  <h3>Make a lab bill (reception)</h3>
  <ol>
    <li>The doctor writes the tests on the slip. The patient comes back to reception.</li>
    <li>Open the patient's profile → <strong>Add lab tests</strong>. Tick the tests, choose the doctor who asked for them and press <strong>Make lab invoice</strong>.</li>
    <li>Print the lab invoice and take payment (full or part), the same way as above.</li>
  </ol>
  <h3>Lab orders</h3>
  <p><a href="lab_orders.php">Lab orders &amp; bills</a> lists every lab bill with its payment state and whether a report is uploaded. Use the filter to find unpaid or waiting ones.</p>
  <h3>Upload a report (lab)</h3>
  <ol>
    <li>In <a href="lab_reports.php">Lab reports</a>, choose the lab order, check the patient name, mobile and test name, and upload the <strong>PDF</strong>.</li>
    <li>The report shows the name of the doctor who asked for the tests.</li>
    <li><strong>A report opens for the patient only when its lab bill is fully paid.</strong> Until then they see a message asking them to pay at reception. As soon as the last payment is recorded, it opens.</li>
    <li>Patients download it on the website with the report number and mobile number, or in their account.</li>
  </ol>
</section>

<section class="panel" id="doctors">
  <h2>6. Doctors, sessions and leave</h2>
  <h3>Add or edit a doctor</h3>
  <p>In <a href="doctors.php">Patients → Doctors &amp; sessions</a>, open a doctor or add a new one:</p>
  <ul>
    <li><strong>Profile:</strong> name as patients see it, specialty, doctor's fee, qualifications, about, years of experience, SLMC number, services, education and photo (JPG, PNG or WebP).</li>
    <li><strong>How patients see this doctor:</strong> <em>Channelling</em> (patients book a number online), <em>OPD / walk-in</em> (duty times shown, no booking) or <em>Appointments only</em> (patients call or WhatsApp and reception books the number).</li>
    <li><strong>Weekly sessions:</strong> tick the days, set the start and end time, the maximum number of patients and the minutes per patient. Patients get numbers in order; the estimated time is the start time plus the minutes per patient. For night duty, set an end time earlier than the start (for example 9.00 pm to 7.00 am).</li>
    <li>Untick <strong>Show on website and take bookings</strong> to hide a doctor without deleting them. Untick <em>On</em> next to a session to stop just that session.</li>
  </ul>
  <h3>Doctor leave</h3>
  <p>In <a href="leaves.php">Doctor leave</a>, choose the doctor, the sessions and the dates, and add a reason patients will see. Online booking is closed for those dates. Remove the leave if plans change.</p>
  <h3>Doctor logins (main admin)</h3>
  <ul>
    <li>In <a href="doctor_accounts.php">Doctor logins</a>, give each doctor a username and a temporary password, or use <em>Create logins for all</em> and print the login slips.</li>
    <li>The doctor must choose their own password the first time they sign in.</li>
    <li>Doctors can also ask for a login themselves at the portal. They appear under <em>Login requests</em>: press <strong>Approve</strong> or <strong>Turn down</strong>.</li>
    <li>Untick <em>On</em> to stop a doctor signing in without deleting anything.</li>
  </ul>
</section>

<section class="panel" id="appointments">
  <h2>7. Appointments and the dashboard</h2>
  <ul>
    <li><a href="index.php">Dashboard</a> shows <strong>today's sessions</strong> with each booked patient, and the latest bookings. Use the buttons to mark each patient <em>Arrived</em>, <em>Completed</em> or <em>No-show</em>. Completed numbers show on the website as "Seen up to No. …".</li>
    <li><a href="appointments.php">Appointments</a>: filter by date, doctor or status, or search by name, phone or reference. Change a booking's status (Booked, Arrived, Completed, Cancelled, No show).</li>
    <li>To add a booking for another day, pick a single date in the filter, then use <strong>Add booking</strong>.</li>
    <li><a href="inbox.php">Inbox</a> collects messages from the contact form, call-back requests and job applications. Mark them as handled when done.</li>
  </ul>
</section>

<section class="panel" id="portal">
  <h2>8. Doctor portal (for doctors)</h2>
  <ul>
    <li>Sign in at <code><?= e(base_url('portal/')) ?></code>. The first time, choose a new password.</li>
    <li><strong>Bookings:</strong> see the patients booked for any date and the next 14 days. Mark patients as arrived or completed.</li>
    <li><strong>My profile:</strong> update qualifications, about me, experience, SLMC number, services, education and photo. Specialty, fees and session times are set by the hospital.</li>
    <li><strong>Questions patients ask (FAQ):</strong> add short questions and answers. They show on the doctor's public page.</li>
    <li><strong>Timetable:</strong> weekly sessions and upcoming leave. To take leave, ask the hospital admin so online booking is closed for those dates.</li>
  </ul>
</section>

<section class="panel" id="website">
  <h2>9. Changing the website</h2>
  <p>Everything on the public site comes from the admin panel. Changes show on the website straight away.</p>
  <ul>
    <li><a href="content.php">Home page</a>: the top photos of the hospital (wide photos, at least 1600 pixels across) and their descriptions.</li>
    <li><a href="specialties.php">Departments</a> and <a href="services.php">General services</a>: names, descriptions and pages.</li>
    <li><a href="pages.php">Pages</a>: About us and other text pages.</li>
    <li><a href="posts.php">Health tips &amp; news</a>: write articles with a photo.</li>
    <li><a href="media.php">Photos &amp; videos</a>: add photos, a video link (YouTube) or a short video file. Only use photos you have permission to show.</li>
    <li><a href="packages.php">Health checks</a>: add packages with prices. While there are none, the site says "Coming soon".</li>
    <li><a href="testimonials.php">Patient reviews</a>, <a href="vacancies.php">Careers</a> and <a href="courses.php">Training</a> courses.</li>
    <li><a href="editor.php"><strong>Visual editor</strong></a> (main admin): the easiest way to change words on the website.
      <ol>
        <li>Choose the page and the language at the top. The website shows in the preview.</li>
        <li>Every text you can change has a dashed outline. Click it.</li>
        <li>On the right, change the English and the Sinhala text, then press <strong>Save</strong>. The preview and the live website change at once.</li>
        <li>Parts like <code>{town}</code> or <code>{n}</code> must stay as they are: the website puts the real value there.</li>
        <li><strong>Back to the original text</strong> puts back the text the website came with.</li>
        <li>Turn <strong>Edit mode</strong> off to click links and move to other pages. Use <strong>Phone view</strong> to see the page as on a phone.</li>
        <li>The hospital name, town, welcome line, address and opening hours can be changed here too. Doctors, departments, articles, photos and prices have their own pages.</li>
      </ol>
    </li>
    <li><a href="translations.php"><strong>Translations</strong></a> (main admin): a list of every Sinhala text on the site, with the English next to it. Use it to check or improve many Sinhala texts at once.</li>
    <li>Use only <strong>real hospital information</strong>. Don't publish sample or test data.</li>
  </ul>
</section>

<section class="panel" id="settings">
  <h2>10. Hospital settings, SMS and staff accounts (main admin)</h2>
  <ul>
    <li><a href="settings.php">Hospital settings</a>: name, address, phone numbers, email, map, social links, opening hours, hospital charge, how many days ahead patients can book, when online booking closes, online channelling price, loyalty discount %, the years shown on the home page, and how patient sign-in codes are sent (SMS or WhatsApp).</li>
    <li><a href="sms.php">SMS messages</a>: enter the SMS provider details and choose who gets messages. Use <em>Send a test SMS</em> to check. <strong>Until SMS is set up, patients don't get booking texts or sign-in codes.</strong></li>
    <li><a href="account.php">Staff accounts</a>:
      <ul>
        <li><strong>Add</strong> an account with a name, username, password and role (Reception, Lab &amp; nurses, Staff or Main admin).</li>
        <li><strong>Change a name or username</strong> in the table and press <em>Save name</em>. The person signs in with the new username and the same password. You can change your own too.</li>
        <li><strong>Change a role</strong> with the role list and <em>Save role</em>.</li>
        <li><strong>Reset a password</strong>: type a new one and press <em>Reset</em>. The person is signed out on every device at once; give them the new password in person.</li>
        <li><strong>Remove</strong> someone who has left, on their last day. They can never sign in again, but their invoices and payments keep their name. Their username becomes free for someone new.</li>
        <li>You can't remove your own account, and there must always be at least one main admin.</li>
      </ul>
    </li>
    <li>Secret keys (SMS, WhatsApp) are never shown again after saving. Leave the box empty to keep the saved one.</li>
  </ul>
</section>

<section class="panel" id="patients">
  <h2>11. What patients can do on the website</h2>
  <ul>
    <li><strong>Find a doctor</strong> by name or specialty, see their sessions and <strong>book online</strong>. They get a number, an estimated time and a reference that starts with <em>FC</em>. They pay at the counter.</li>
    <li><strong>Check or cancel</strong> a booking with the reference and mobile number.</li>
    <li><strong>OPD:</strong> see which doctors are on duty today and the specialist clinics, with "Seen up to No. …" from the desk.</li>
    <li><strong>My account:</strong> sign in with name and mobile number and a 6-digit code (by SMS or WhatsApp, valid 5 minutes) to see appointments, bills and lab reports.</li>
    <li><strong>Lab reports:</strong> download with the report number and mobile number, once the lab bill is paid.</li>
    <li>Read health tips, see photos and videos, health checks, careers and training, contact the hospital or ask for a call back. The whole site works in <strong>English and Sinhala</strong>.</li>
  </ul>
</section>

<section class="panel" id="day">
  <h2>12. End of day</h2>
  <ol>
    <li>Open <a href="day.php">Day summary</a> and pick the date.</li>
    <li>Check the number of patients, the invoices, <strong>cash</strong> and <strong>online</strong> totals, and anything still due.</li>
    <li>Count the cash drawer against the cash total. Download the CSV if the office needs it.</li>
    <li>Sign out.</li>
  </ol>
</section>

<section class="panel" id="help">
  <h2>13. Problems and safety</h2>
  <ul>
    <li><strong>Can't sign in:</strong> check the username and Caps Lock (use Show to see the password). After 5 tries, wait 15 minutes, or ask the main admin to reset the password.</li>
    <li><strong>A patient can't open their report:</strong> the lab bill is probably not fully paid. Open the lab invoice and record the payment.</li>
    <li><strong>A doctor is missing from booking:</strong> check <em>Show on website and take bookings</em> is ticked, they have weekly sessions and are not on leave that day.</li>
    <li><strong>A photo won't upload:</strong> use JPG, PNG or WebP under 4 MB.</li>
    <li>Never share your password or write it where others can see it. Each person uses their own account, so the records show who did what.</li>
    <li>Patient details are private. Only look up patients you are helping.</li>
  </ul>
</section>
</div>
<?php admin_footer(); ?>
