<?php
declare(strict_types=1);

/**
 * Demo content seeder. Called by install.php.
 * Produces a complete, believable OMSU Lubang Campus dataset spanning every
 * workflow state so the dashboards, calendar and archive are populated.
 */

function seed_slug(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-') ?: 'item';
}

/** Build a tiny but valid single-page PDF so demo downloads really work. */
function demo_pdf(string $title, string $subtitle = 'OMSU Lubang Campus · Student Affairs & Services'): string
{
    $escape = static fn(string $s): string => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    $lines = [
        'BT /F1 20 Tf 64 760 Td (' . $escape($title) . ') Tj ET',
        'BT /F2 10 Tf 64 738 Td (' . $escape($subtitle) . ') Tj ET',
        'BT /F2 11 Tf 64 700 Td (This is a sample document generated for the SAS CMS demonstration.) Tj ET',
        'BT /F2 11 Tf 64 682 Td (Replace it with the official memorandum or form from your unit.) Tj ET',
        'BT /F2 9 Tf 64 90 Td (SAS Announcements and Information CMS) Tj ET',
    ];
    $content = implode("\n", $lines);

    $objects = [
        '<</Type/Catalog/Pages 2 0 R>>',
        '<</Type/Pages/Kids[3 0 R]/Count 1>>',
        '<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F1 5 0 R/F2 6 0 R>>>>>>',
        "<</Length " . strlen($content) . ">>\nstream\n" . $content . "\nendstream",
        '<</Type/Font/Subtype/Type1/BaseFont/Helvetica-Bold>>',
        '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>',
    ];

    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $i => $body) {
        $offsets[$i + 1] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
    }
    $xrefAt = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf('%010d 00000 n ', $offset) . "\n";
    }
    $pdf .= "trailer\n<</Size " . (count($objects) + 1) . "/Root 1 0 R>>\nstartxref\n" . $xrefAt . "\n%%EOF";
    return $pdf;
}

/** A generated poster image, so the demo feed shows inline media without binaries. */
function demo_poster(string $title, string $unit, string $color): string
{
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

    $lines = array_slice(explode("\n", wordwrap($title, 30, "\n", true)), 0, 3);
    $text  = '';
    foreach ($lines as $i => $line) {
        $text .= '<tspan x="90" dy="' . ($i === 0 ? 0 : 74) . '">' . $h($line) . '</tspan>';
    }

    $grid = '';
    for ($x = 150; $x < 1200; $x += 150) {
        $grid .= 'M' . $x . ' 0V750';
    }
    for ($y = 150; $y < 750; $y += 150) {
        $grid .= 'M0 ' . $y . 'H1200';
    }

    return '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="750" viewBox="0 0 1200 750">'
        . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
        . '<stop offset="0" stop-color="' . $h($color) . '" stop-opacity=".9"/>'
        . '<stop offset=".65" stop-color="' . $h($color) . '" stop-opacity=".25"/>'
        . '<stop offset="1" stop-color="#05070d" stop-opacity="1"/></linearGradient></defs>'
        . '<rect width="1200" height="750" fill="#05070d"/>'
        . '<rect width="1200" height="750" fill="url(#g)"/>'
        . '<path d="' . $grid . '" stroke="#ffffff" stroke-opacity=".07" stroke-width="1"/>'
        . '<circle cx="1030" cy="140" r="120" fill="#ffffff" fill-opacity=".07"/>'
        . '<circle cx="1030" cy="140" r="58" fill="' . $h($color) . '" fill-opacity=".75"/>'
        . '<text x="90" y="120" font-family="Inter, Segoe UI, sans-serif" font-size="19" letter-spacing="6" fill="#ffffff" fill-opacity=".8">'
        . mb_strtoupper($h($unit)) . '</text>'
        . '<text x="90" y="430" font-family="Sora, Inter, sans-serif" font-size="56" font-weight="600" fill="#ffffff">' . $text . '</text>'
        . '<text x="90" y="700" font-family="Inter, Segoe UI, sans-serif" font-size="17" fill="#ffffff" fill-opacity=".55">OMSU Lubang Campus · Student Affairs &amp; Services</text>'
        . '</svg>';
}

function seed_database(bool $force = false): array
{
    $log = [];
    $existing = (int) scalar('SELECT COUNT(*) FROM users');
    if ($existing > 0 && !$force) {
        return ['Database already contains ' . $existing . ' accounts — seed skipped.'];
    }

    if ($force) {
        foreach (['announcement_reviews', 'announcement_media', 'announcement_attachments', 'events', 'notifications',
                  'audit_logs', 'announcements', 'users', 'announcement_categories', 'sas_units', 'settings'] as $table) {
            q('DELETE FROM ' . $table);
        }
        if (config('driver') === 'sqlite') {
            // Keep demo identifiers stable (announcement #1, #2, …) across re-seeds.
            try {
                db()->exec('DELETE FROM sqlite_sequence');
            } catch (Throwable $e) {
                // sqlite_sequence only exists once an AUTOINCREMENT table has been used.
            }
        }
        $log[] = 'Existing rows cleared.';
    }

    $now   = date('Y-m-d H:i:s');
    $today = time();
    $day   = static fn(int $offset): string => date('Y-m-d', $today + ($offset * 86400));
    $stamp = static fn(int $offset): string => date('Y-m-d H:i:s', $today + ($offset * 86400));

    /* ---------------- SAS units ---------------- */
    $units = [
        ['Office of the Registrar', 'registrar', 'Enrollment schedules, registration reminders, academic calendar updates, document-related announcements, and registrar advisories.', 'registrar@omsu.edu.ph', 'Administration Building, Room 102', 'Mon–Fri · 8:00 AM – 5:00 PM', "Enrollment and registration\nTranscript of records and certifications\nAcademic calendar inquiries\nStudent records correction", '#4f7cff', 'file', 1],
        ['Office of Admission', 'admission', 'Admission requirements, application schedules, entrance examination announcements, qualification results, and enrollment instructions.', 'admission@omsu.edu.ph', 'Admission Office, Ground Floor', 'Mon–Fri · 8:00 AM – 4:00 PM', "Freshmen application processing\nEntrance examination administration\nQualification screening\nTransfer and returnee evaluation", '#22d3ee', 'graduation', 2],
        ['Guidance and Counseling Office', 'guidance', 'Counseling schedules, guidance programs, mental health awareness activities, career guidance, and student development programs.', 'guidance@omsu.edu.ph', 'Student Center, 2nd Floor', 'Mon–Fri · 8:00 AM – 5:00 PM', "Individual and group counseling\nCareer and placement guidance\nMental health programs\nStudent development workshops", '#a855f7', 'compass', 3],
        ['Medical and Dental Clinic', 'medical', 'Medical examination schedules, health advisories, wellness activities, clinic schedules, and health reminders.', 'clinic@omsu.edu.ph', 'Campus Clinic, near the Gymnasium', 'Mon–Fri · 7:30 AM – 4:30 PM', "Medical and dental consultations\nAnnual physical examinations\nHealth advisories and monitoring\nFirst aid and emergency response", '#fb7185', 'heart', 4],
        ['University Library', 'library', 'Library schedules, operating hours, borrowing policies, new resources, library activities, and service advisories.', 'library@omsu.edu.ph', 'Learning Resource Center, 2nd Floor', 'Mon–Fri · 8:00 AM – 7:00 PM', "Book and periodical lending\nReference and research assistance\nInternet and e-library access\nLibrary orientation sessions", '#34d399', 'book', 5],
        ['Student Affairs and Services', 'sas', 'Student welfare announcements, student policies, orientations, student activities, campus-wide SAS programs, and general student advisories.', 'sas@omsu.edu.ph', 'SAS Office, Student Center', 'Mon–Fri · 8:00 AM – 5:00 PM', "Student welfare programs\nCampus-wide orientations and activities\nStudent policy guidance\nStudent assistance and referrals", '#f59e0b', 'megaphone', 6],
        ['Student Organization Office', 'student-organization', 'Organization registration, accreditation, membership drives, leadership training, meetings, and organization activities.', 'orgs@omsu.edu.ph', 'Student Center, Room 204', 'Mon–Fri · 9:00 AM – 4:00 PM', "Organization registration and renewal\nAccreditation processing\nLeadership training programs\nStudent activity approvals", '#8b5cf6', 'users', 7],
        ['Scholarship and Financial Assistance', 'scholarship', 'Scholarship applications, qualifications, requirements, submission deadlines, available grants, and scholarship advisories.', 'scholarship@omsu.edu.ph', 'SAS Annex, Room 3', 'Mon–Fri · 8:00 AM – 5:00 PM', "Scholarship application processing\nGrant and assistance screening\nBeneficiary orientation\nFinancial assistance advisories", '#ec4899', 'wallet', 8],
        ['The Lubang Scholar — Student Publication', 'student-publication', 'Publication releases, editorial activities, campus journalism opportunities, press conferences, writing competitions, and recruitment announcements.', 'publication@omsu.edu.ph', 'Publication Room, Student Center', 'Mon–Fri · 10:00 AM – 6:00 PM', "Campus newspaper releases\nLiterary and editorial activities\nJournalism training and workshops\nPress conference coverage", '#eab308', 'newspaper', 9],
        ['Sports and Physical Development', 'sports', 'Sports tryouts, training schedules, intramurals, team selection, tournaments, and sports-related activities.', 'sports@omsu.edu.ph', 'Sports Office, Gymnasium', 'Mon–Sat · 7:00 AM – 6:00 PM', "Intramurals and tournaments\nVarsity team tryouts\nTraining schedules\nSports equipment and facility requests", '#22c55e', 'trophy', 10],
        ['Social and Cultural Affairs', 'social-cultural', 'Cultural celebrations, arts activities, competitions, performances, cultural programs, and student participation opportunities.', 'culture@omsu.edu.ph', 'Cultural Affairs Office, Student Center', 'Mon–Fri · 9:00 AM – 5:00 PM', "Cultural programs and celebrations\nPerforming arts auditions\nArts competitions and exhibits\nStudent cultural organizations", '#f43f5e', 'palette', 11],
    ];

    $unitIds = [];
    foreach ($units as $u) {
        $unitIds[$u[1]] = insert_row('sas_units', [
            'unit_name'       => $u[0],
            'slug'            => $u[1],
            'description'     => $u[2],
            'contact_details' => $u[3],
            'location'        => $u[4],
            'office_hours'    => $u[5],
            'services'        => $u[6],
            'color'           => $u[7],
            'icon'            => $u[8],
            'sort_order'      => $u[9],
            'status'          => 'active',
            'created_at'      => $now,
        ]);
    }
    $log[] = 'Created 11 SAS units.';

    /* ---------------- categories ---------------- */
    $categories = [
        ['General Announcement', 'general', 'Standard campus information and notices.', '#5eead4', 'megaphone'],
        ['Deadline', 'deadline', 'Submission and application cut-offs.', '#fb7185', 'clock'],
        ['Activity', 'activity', 'Events, programs and student activities.', '#a855f7', 'sparkles'],
        ['Advisory', 'advisory', 'Service interruptions, reminders and advisories.', '#f59e0b', 'alert'],
        ['Policy', 'policy', 'Guidelines, rules and official policies.', '#60a5fa', 'shield'],
        ['Academic Calendar', 'academic-calendar', 'Enrollment, examination and term schedules.', '#4f7cff', 'calendar'],
        ['Health Advisory', 'health-advisory', 'Medical, dental and wellness information.', '#fb7185', 'heart'],
        ['Opportunity', 'opportunity', 'Recruitment, grants and participation calls.', '#34d399', 'star'],
    ];
    $catIds = [];
    foreach ($categories as $c) {
        $catIds[$c[1]] = insert_row('announcement_categories', [
            'category_name' => $c[0],
            'slug'          => $c[1],
            'description'   => $c[2],
            'color'         => $c[3],
            'icon'          => $c[4],
            'is_active'     => 1,
            'created_at'    => $now,
        ]);
    }
    $log[] = 'Created 8 announcement categories.';

    /* ---------------- accounts ---------------- */
    $hashManager  = password_hash('manager123', PASSWORD_DEFAULT);
    $hashApprover = password_hash('approver123', PASSWORD_DEFAULT);
    $hashAdmin    = password_hash('admin123', PASSWORD_DEFAULT);

    $users = [
        ['Dr. Elena M. Villanueva', 'admin', 'admin@omsu.edu.ph', $hashAdmin, 'admin', null],
        ['Prof. Ramon C. Aguilar', 'approver', 'sas.director@omsu.edu.ph', $hashApprover, 'approver', 'sas'],
        ['Maria Lourdes P. Santos', 'registrar', 'registrar@omsu.edu.ph', $hashManager, 'manager', 'registrar'],
        ['Josefino T. Reyes', 'admission', 'admission@omsu.edu.ph', $hashManager, 'manager', 'admission'],
        ['Ana Marie C. Delos Reyes', 'guidance', 'guidance@omsu.edu.ph', $hashManager, 'manager', 'guidance'],
        ['Dr. Felicidad R. Bautista', 'medical', 'clinic@omsu.edu.ph', $hashManager, 'manager', 'medical'],
        ['Benjamin S. Ocampo', 'library', 'library@omsu.edu.ph', $hashManager, 'manager', 'library'],
        ['Atty. Cecilia D. Mangubat', 'sas', 'sas.office@omsu.edu.ph', $hashManager, 'manager', 'sas'],
        ['Rodel B. Hernandez', 'orgs', 'orgs@omsu.edu.ph', $hashManager, 'manager', 'student-organization'],
        ['Grace Ann L. Mercado', 'scholarship', 'scholarship@omsu.edu.ph', $hashManager, 'manager', 'scholarship'],
        ['Paolo Miguel S. Cruz', 'publication', 'publication@omsu.edu.ph', $hashManager, 'manager', 'student-publication'],
        ['Coach Erwin D. Salazar', 'sports', 'sports@omsu.edu.ph', $hashManager, 'manager', 'sports'],
        ['Liza P. Fernandez', 'culture', 'culture@omsu.edu.ph', $hashManager, 'manager', 'social-cultural'],
    ];
    $userIds = [];
    foreach ($users as $u) {
        $userIds[$u[1]] = insert_row('users', [
            'full_name'  => $u[0],
            'username'   => $u[1],
            'email'      => $u[2],
            'password'   => $u[3],
            'role'       => $u[4],
            'unit_id'    => $u[5] ? $unitIds[$u[5]] : null,
            'status'     => 'active',
            'last_login' => $stamp(-1),
            'created_at' => $stamp(-120),
        ]);
    }
    $log[] = 'Created 13 accounts (1 admin, 1 approver, 11 unit managers).';

    /* ---------------- announcements ---------------- */
    $items = [
        [
            'title' => 'Scholarship Applications for Second Semester AY 2026–2027 Now Open',
            'unit' => 'scholarship', 'cat' => 'deadline', 'author' => 'scholarship',
            'priority' => 'urgent', 'status' => 'published',
            'publish' => -2, 'deadline' => 7, 'expiry' => 8, 'event' => null, 'featured' => 1, 'views' => 864,
            'summary' => 'Qualified students may now apply for institutional and grant-in-aid scholarships for the second semester. Submit complete requirements on or before December 15, 2026.',
            'content' => "The Scholarship and Financial Assistance Unit announces the opening of applications for the second semester of Academic Year 2026–2027. Qualified students are encouraged to prepare their documents early and submit them within the prescribed period.\n\nAvailable programs include institutional scholarships, grant-in-aid assistance, and student assistantship slots. Applicants must present a complete record of grades, a certificate of indigency where applicable, and a duly signed application form.\n\nApplication Deadline: December 15, 2026\nSubmission Venue: Scholarship Unit, SAS Annex, OMSU Lubang Campus\nRequirements: Application form, latest grade report, certificate of enrollment, and supporting documents\n\nLate and incomplete submissions will not be accepted. Inquiries may be directed to the Scholarship Unit during office hours.",
            'attachments' => [['Scholarship Application Form.pdf', 'application/pdf'], ['List of Scholarship Requirements.pdf', 'application/pdf']],
        ],
        [
            'title' => 'Second Semester Enrollment Schedule and Registration Reminders',
            'unit' => 'registrar', 'cat' => 'academic-calendar', 'author' => 'registrar',
            'priority' => 'important', 'status' => 'published',
            'publish' => -6, 'deadline' => 28, 'expiry' => 120, 'event' => 28, 'featured' => 1, 'views' => 1240,
            'summary' => 'Enrollment for the second semester runs from January 5 to 9, 2027. Review the schedule, requirements, and advising flow before your assigned date.',
            'content' => "The Office of the Registrar releases the enrollment schedule for the second semester of AY 2026–2027. Students are advised to follow their assigned schedule to avoid congestion at the registration counters.\n\nJanuary 5 — Fourth year and graduating students\nJanuary 6 — Third year students\nJanuary 7 — Second year students\nJanuary 8 — First year students\nJanuary 9 — Late enrollment and adjustment period\n\nPlease bring your student ID, previous semester grade report, and a completed advising form signed by your program chair. Students with unsettled accounts must coordinate with the Cashier before proceeding to registration.\n\nRegistration counters open at 8:00 AM and close at 4:30 PM. Online advising requests may be submitted through your program chair two days before your scheduled date.",
            'attachments' => [['Enrollment Flowchart Second Semester.pdf', 'application/pdf']],
        ],
        [
            'title' => 'Mind Over Matter: Guidance Week 2027 Mental Health Series',
            'unit' => 'guidance', 'cat' => 'activity', 'author' => 'guidance',
            'priority' => 'normal', 'status' => 'published',
            'publish' => -8, 'deadline' => null, 'expiry' => 50, 'event' => 35, 'featured' => 0, 'views' => 412,
            'summary' => 'A week of talks, workshops, and wellness activities focused on student mental health, resilience, and peer support. January 12–14, 2027 at the campus gymnasium.',
            'content' => "The Guidance and Counseling Office invites all students to Mind Over Matter, the 2027 Guidance Week mental health series. The program brings together counselors, student volunteers, and invited speakers for three days of conversations on wellbeing and resilience.\n\nDay 1 — Understanding anxiety and academic pressure\nDay 2 — Peer support and building safe spaces\nDay 3 — Career hope and moving forward\n\nActivities include guided wellness sessions, an expressive arts corner, a listening lounge, and free individual consultations. Attendance is open to all students and requires no pre-registration.\n\nFor students who prefer a private conversation, walk-in counseling slots are available at the Guidance Office throughout the week.",
            'attachments' => [],
        ],
        [
            'title' => 'Library Extends Operating Hours During Final Examinations',
            'unit' => 'library', 'cat' => 'advisory', 'author' => 'library',
            'priority' => 'normal', 'status' => 'published',
            'publish' => -3, 'deadline' => null, 'expiry' => 30, 'event' => null, 'featured' => 0, 'views' => 537,
            'summary' => 'The University Library will stay open until 9:00 PM on weekdays from December 10 to 18, 2026 to support students during final examinations.',
            'content' => "To support students during the final examination period, the University Library will extend its operating hours from December 10 to 18, 2026.\n\nExtended hours: 8:00 AM to 9:00 PM, Monday to Friday.\nRegular weekend hours remain 8:00 AM to 5:00 PM.\n\nDiscussion rooms may be reserved at the circulation desk for group review sessions, limited to two hours per group. Borrowing transactions will close thirty minutes before the library closes.\n\nStudents are reminded to observe silence in reading areas and to return borrowed materials before the end of the semester.",
            'attachments' => [],
        ],
        [
            'title' => 'Free Medical and Dental Mission for All Students',
            'unit' => 'medical', 'cat' => 'health-advisory', 'author' => 'medical',
            'priority' => 'important', 'status' => 'published',
            'publish' => -4, 'deadline' => null, 'expiry' => 12, 'event' => 4, 'featured' => 0, 'views' => 689,
            'summary' => 'Free consultations, dental check-ups, and basic laboratory screening will be offered at the campus clinic on December 12, 2026, 8:00 AM to 3:00 PM.',
            'content' => "The Medical and Dental Clinic, in partnership with the campus health volunteers, will conduct a free medical and dental mission for all enrolled students.\n\nServices include general medical consultations, dental check-ups and cleaning, blood pressure and blood sugar screening, and health education. Students are encouraged to come early as slots are served on a first-come, first-served basis.\n\nDate: December 12, 2026\nTime: 8:00 AM – 3:00 PM\nVenue: Campus Clinic and adjacent activity area\n\nPlease bring your student ID and a valid medical record if available. Students below 18 years old must present a parent's consent for dental procedures.",
            'attachments' => [],
        ],
        [
            'title' => 'Entrance Examination Results for AY 2027–2028 Released',
            'unit' => 'admission', 'cat' => 'general', 'author' => 'admission',
            'priority' => 'important', 'status' => 'published',
            'publish' => -1, 'deadline' => null, 'expiry' => 90, 'event' => null, 'featured' => 0, 'views' => 2103,
            'summary' => 'Applicants may now view their entrance examination results at the Admission Office. Qualified applicants should confirm their slot within ten working days.',
            'content' => "The Office of Admission announces that the results of the entrance examination for Academic Year 2027–2028 are now available.\n\nApplicants may verify their results at the Admission Office from 8:00 AM to 4:00 PM, Monday to Friday. Please present a valid ID and your examination permit.\n\nQualified applicants must confirm their enrollment slot within ten working days from the release of results. Confirmation includes submitting the admission confirmation form and paying the reservation fee at the Cashier.\n\nApplicants who did not qualify may inquire about available programs and alternative admission pathways with the Admission Office.",
            'attachments' => [],
        ],
        [
            'title' => 'Intramurals 2027: Tryouts for Basketball and Volleyball',
            'unit' => 'sports', 'cat' => 'activity', 'author' => 'sports',
            'priority' => 'normal', 'status' => 'published',
            'publish' => -7, 'deadline' => 10, 'expiry' => 45, 'event' => 10, 'featured' => 0, 'views' => 356,
            'summary' => 'Open tryouts for the college basketball and volleyball teams will be held on December 18, 2026 at the campus gymnasium. All enrolled students may join.',
            'content' => "The Sports and Physical Development Office invites all interested students to the official tryouts for the Intramurals 2027 basketball and volleyball tournaments.\n\nDate: December 18, 2026\nTime: 1:00 PM – 5:00 PM\nVenue: OMSU Lubang Gymnasium\n\nParticipants must present a valid student ID and a medical clearance from the campus clinic. Playing attire and proper footwear are required. Teams may register their intent to join at the Sports Office until December 15.\n\nSelected players will be announced after the tryouts and will begin formal training in January.",
            'attachments' => [],
        ],
        [
            'title' => 'The Lubang Scholar Opens Recruitment for Student Journalists',
            'unit' => 'student-publication', 'cat' => 'opportunity', 'author' => 'publication',
            'priority' => 'normal', 'status' => 'published',
            'publish' => -9, 'deadline' => 12, 'expiry' => 40, 'event' => null, 'featured' => 0, 'views' => 298,
            'summary' => 'The official student publication is looking for writers, photographers, layout artists, and editors for the second semester. Applications close December 20, 2026.',
            'content' => "The Lubang Scholar, the official student publication of OMSU Lubang Campus, is opening its editorial staff recruitment for the second semester.\n\nAvailable positions: news writer, feature writer, sports writer, photo journalist, layout artist, and copy editor.\n\nApplicants should submit a letter of intent, a sample work appropriate to the position, and their latest grade report. No prior publication experience is required for writers and photographers; training will be provided.\n\nDeadline: December 20, 2026\nSubmission: Publication Room, Student Center, or via the publication's official email\n\nSelected applicants will be invited to an orientation and editorial workshop in January.",
            'attachments' => [],
        ],
        [
            'title' => 'Cultural Night 2027: Auditions and Performance Slots',
            'unit' => 'social-cultural', 'cat' => 'activity', 'author' => 'culture',
            'priority' => 'normal', 'status' => 'published',
            'publish' => -10, 'deadline' => 20, 'expiry' => 55, 'event' => 42, 'featured' => 0, 'views' => 231,
            'summary' => 'Student performers, dance groups, bands, and spoken word artists are invited to audition for Cultural Night 2027. Auditions open until December 28, 2026.',
            'content' => "The Social and Cultural Affairs Office is now accepting audition requests for Cultural Night 2027, the campus celebration of Filipino arts and student creativity.\n\nWho may join: individual performers, bands, dance troupes, spoken word artists, and theater groups composed of currently enrolled students.\n\nAuditions: December 27–28, 2026 at the Student Center stage\nPerformance date: February 6, 2027\n\nEach act must prepare a three-minute piece. Cultural and folk performances are highly encouraged. Groups must submit a list of members and a brief act description to the Cultural Affairs Office before the audition.\n\nSelected performances will receive rehearsal schedules and technical support from the production team.",
            'attachments' => [],
        ],
        [
            'title' => 'Student Organization Registration and Renewal Deadline',
            'unit' => 'student-organization', 'cat' => 'deadline', 'author' => 'orgs',
            'priority' => 'urgent', 'status' => 'published',
            'publish' => -11, 'deadline' => 9, 'expiry' => 10, 'event' => null, 'featured' => 0, 'views' => 501,
            'summary' => 'All student organizations must complete registration or renewal for AY 2026–2027 on or before December 17, 2026 to remain accredited on campus.',
            'content' => "The Student Organization Office reminds all accredited and applying student organizations to complete their registration or renewal for the current academic year.\n\nRequirements:\n1. Accomplished organization registration form\n2. Updated constitution and by-laws\n3. List of officers and members with signatures\n4. Moderation adviser endorsement\n5. Accomplishment report and financial statement for the previous term\n\nDeadline: December 17, 2026\nVenue: Student Organization Office, Student Center Room 204\n\nOrganizations that fail to renew within the deadline will be tagged inactive and may not conduct campus activities, collect fees, or reserve facilities until fully registered.",
            'attachments' => [['Organization Renewal Checklist.pdf', 'application/pdf']],
        ],
        [
            'title' => 'Document Request Advisory: End-of-Semester Processing',
            'unit' => 'registrar', 'cat' => 'advisory', 'author' => 'registrar',
            'priority' => 'normal', 'status' => 'published',
            'publish' => -13, 'deadline' => null, 'expiry' => 60, 'event' => null, 'featured' => 0, 'views' => 447,
            'summary' => 'Requests for transcripts, certifications, and other records are accepted until December 19, 2026 for release before the semestral break.',
            'content' => "Students who need transcripts of records, certificates of enrollment, and other academic documents are advised to file their requests before the end of the semester.\n\nCut-off for pre-holiday processing: December 19, 2026\nRelease of requested documents: three to five working days after payment\n\nRequests filed after the cut-off will be processed when office operations resume in January. Please keep your official receipt and claim stub when following up.\n\nFor urgent documents, coordinate with the Registrar's Office to check whether expedited processing is available.",
            'attachments' => [],
        ],
        [
            'title' => 'Mandatory Student Orientation for New Enrollees',
            'unit' => 'sas', 'cat' => 'activity', 'author' => 'sas',
            'priority' => 'normal', 'status' => 'published',
            'publish' => -15, 'deadline' => null, 'expiry' => 45, 'event' => 31, 'featured' => 0, 'views' => 318,
            'summary' => 'All newly enrolled students for the second semester must attend the SAS orientation on January 8, 2027 at the campus gymnasium, 8:00 AM.',
            'content' => "The Student Affairs and Services Office will hold a mandatory orientation for all new enrollees of the second semester.\n\nDate: January 8, 2027\nTime: 8:00 AM – 12:00 NN\nVenue: OMSU Lubang Gymnasium\n\nTopics include student welfare services, campus policies, health and guidance services, scholarship opportunities, and student organization involvement. Representatives from each SAS unit will be available to answer questions.\n\nAttendance will be recorded. Students who cannot attend must file an excuse letter with the SAS Office within three days after the orientation and attend the make-up session.",
            'attachments' => [],
        ],
        [
            'title' => 'Scholarship Orientation for New Grantees',
            'unit' => 'scholarship', 'cat' => 'activity', 'author' => 'scholarship',
            'priority' => 'normal', 'status' => 'pending',
            'publish' => 2, 'deadline' => null, 'expiry' => 60, 'event' => 20, 'featured' => 0, 'views' => 0,
            'summary' => 'Newly approved scholars are required to attend the grant orientation on January 15, 2027 to sign their scholarship agreement and receive their grant guidelines.',
            'content' => "The Scholarship and Financial Assistance Unit will hold an orientation for newly approved scholars for the second semester.\n\nDate: January 15, 2027\nTime: 1:00 PM – 3:00 PM\nVenue: SAS Annex Conference Room\n\nGrantees must bring a valid student ID and a photocopy of their grant approval. The orientation covers grant conditions, maintaining academic requirements, and the release schedule of financial assistance.\n\nAttendance is required before the first grant release. Please confirm attendance with the Scholarship Unit two days before the activity.",
            'attachments' => [],
        ],
        [
            'title' => 'Revised Guidelines on Student Organization Accreditation',
            'unit' => 'student-organization', 'cat' => 'policy', 'author' => 'orgs',
            'priority' => 'important', 'status' => 'pending',
            'publish' => 3, 'deadline' => null, 'expiry' => 180, 'event' => null, 'featured' => 0, 'views' => 0,
            'summary' => 'The Student Organization Office releases updated accreditation guidelines covering adviser requirements, activity proposals, and financial reporting.',
            'content' => "In line with the campus thrust for accountable student leadership, the Student Organization Office releases the revised guidelines for student organization accreditation effective the second semester.\n\nKey changes include a required moderation adviser meeting each term, submission of activity proposals at least ten working days before implementation, and a standardized financial report format for all organizations.\n\nOrganizations applying for renewal must attach the revised compliance form. A copy of the guidelines is available at the Student Organization Office and will be discussed in the organization leaders' assembly.\n\nFor questions and clarifications, please contact the Student Organization Office during office hours.",
            'attachments' => [],
        ],
        [
            'title' => 'Medical Certificate Requirement for PE and Sports Activities',
            'unit' => 'medical', 'cat' => 'advisory', 'author' => 'medical',
            'priority' => 'normal', 'status' => 'returned',
            'publish' => 0, 'deadline' => 15, 'expiry' => 60, 'event' => null, 'featured' => 0, 'views' => 0,
            'summary' => 'Students joining physical education activities and sports tryouts must secure a medical certificate from the campus clinic before participation.',
            'content' => "Students participating in physical education classes, intramurals, and sports tryouts are required to secure a medical certificate from the campus clinic.\n\nPlease present your student ID and disclose existing conditions during the screening. The certificate is valid for one semester and may be used for all physical activities within that period.\n\nScreening schedule: Monday to Friday, 8:00 AM to 4:00 PM. Processing takes one working day.",
            'attachments' => [],
        ],
        [
            'title' => 'Campus Journalism Workshop Series (Working Draft)',
            'unit' => 'student-publication', 'cat' => 'activity', 'author' => 'publication',
            'priority' => 'normal', 'status' => 'draft',
            'publish' => 14, 'deadline' => null, 'expiry' => 90, 'event' => 14, 'featured' => 0, 'views' => 0,
            'summary' => 'A three-part workshop on news writing, photojournalism, and editorial design for student writers and publication staff.',
            'content' => "Draft outline for the Campus Journalism Workshop Series.\n\nSession 1 — News writing and interviewing\nSession 2 — Photojournalism and visual storytelling\nSession 3 — Editorial design and publication production\n\nThe publication is still finalizing speakers and the venue. This draft is not yet submitted for approval.",
            'attachments' => [],
        ],
        [
            'title' => 'Guidance Counseling Schedule for January 2027',
            'unit' => 'guidance', 'cat' => 'general', 'author' => 'guidance',
            'priority' => 'normal', 'status' => 'approved',
            'publish' => 15, 'deadline' => null, 'expiry' => 70, 'event' => 15, 'featured' => 0, 'views' => 0,
            'summary' => 'Individual counseling slots for January 2027 are now posted. Students may reserve a slot at the Guidance Office or through their program adviser.',
            'content' => "The Guidance and Counseling Office releases the individual counseling schedule for January 2027.\n\nSlots are available every Tuesday and Thursday, 9:00 AM to 11:30 AM and 1:30 PM to 3:30 PM. Students may reserve a slot at the Guidance Office or through a referral from their program adviser.\n\nCounseling sessions are confidential. Students in crisis may walk in during office hours and will be accommodated immediately.",
            'attachments' => [],
        ],
        [
            'title' => 'First Semester Final Examination Schedule',
            'unit' => 'registrar', 'cat' => 'academic-calendar', 'author' => 'registrar',
            'priority' => 'important', 'status' => 'archived',
            'publish' => -60, 'deadline' => null, 'expiry' => -8, 'event' => null, 'featured' => 0, 'views' => 1587,
            'summary' => 'The final examination schedule for the first semester of AY 2026–2027, including room assignments and examination guidelines.',
            'content' => "The Office of the Registrar releases the final examination schedule for the first semester of AY 2026–2027.\n\nExaminations will run from December 1 to 5, 2026. Students must check their room assignments through their program chair. Please bring your student ID and observe examination rules.\n\nThis announcement has been archived. For current schedules, please refer to the latest Registrar announcements.",
            'attachments' => [],
        ],
        [
            'title' => 'Library Orientation for Freshmen, First Semester',
            'unit' => 'library', 'cat' => 'activity', 'author' => 'library',
            'priority' => 'normal', 'status' => 'archived',
            'publish' => -95, 'deadline' => null, 'expiry' => -40, 'event' => null, 'featured' => 0, 'views' => 726,
            'summary' => 'Orientation sessions on library services, borrowing policies, and e-resource access for first-year students during the first semester.',
            'content' => "The University Library conducted its freshman orientation program covering the use of the online catalog, borrowing procedures, and available electronic resources.\n\nThe activity has concluded and this announcement is retained for reference. Students who missed the orientation may request a short library briefing at the circulation desk.",
            'attachments' => [],
        ],
    ];

    $annIds = [];
    foreach ($items as $index => $item) {
        $created = $stamp(-max(1, abs($index - 12)) - 2);
        $id = insert_row('announcements', [
            'unit_id'      => $unitIds[$item['unit']],
            'category_id'  => $catIds[$item['cat']],
            'user_id'      => $userIds[$item['author']],
            'title'        => $item['title'],
            'slug'         => seed_slug($item['title']),
            'summary'      => $item['summary'],
            'content'      => $item['content'],
            'priority'     => $item['priority'],
            'status'       => $item['status'],
            'event_date'   => $item['event'] !== null ? $day($item['event']) : null,
            'deadline'     => $item['deadline'] !== null ? $day($item['deadline']) : null,
            'location'     => $item['unit'] === 'scholarship' ? 'Scholarship Unit, SAS Annex' : null,
            'publish_date' => $day($item['publish']),
            'expiry_date'  => $item['expiry'] !== null ? $day($item['expiry']) : null,
            'is_featured'  => $item['featured'],
            'views'        => $item['views'],
            'published_at' => in_array($item['status'], ['published', 'archived'], true) ? $stamp($item['publish']) : null,
            'created_at'   => $created,
            'updated_at'   => $item['status'] === 'draft' ? $stamp(-1) : $created,
        ]);
        $annIds[$index] = $id;

        foreach ($item['attachments'] as $att) {
            $dir = rtrim((string) config('uploads_dir'), '/') . '/announcements/' . $id;
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $fileBase = seed_slug(pathinfo($att[0], PATHINFO_FILENAME));
            $fileName = $fileBase . '.pdf';
            @file_put_contents($dir . '/' . $fileName, demo_pdf(pathinfo($att[0], PATHINFO_FILENAME)));
            insert_row('announcement_attachments', [
                'announcement_id' => $id,
                'file_name'       => $att[0],
                'file_path'       => 'uploads/announcements/' . $id . '/' . $fileName,
                'file_type'       => $att[1],
                'file_size'       => (int) @filesize($dir . '/' . $fileName),
                'uploaded_at'     => $created,
            ]);
        }
    }
    $log[] = 'Created ' . count($items) . ' announcements across every workflow state.';

    /* ---------------- inline media ---------------- */
    $posters = 0;
    $posterRows = all("SELECT a.id, a.title, u.unit_name, u.color
                         FROM announcements a LEFT JOIN sas_units u ON u.id = a.unit_id
                        WHERE a.status = 'published' ORDER BY a.id LIMIT 3");
    foreach ($posterRows as $row) {
        $dir = rtrim((string) config('uploads_dir'), '/') . '/announcements/' . (int) $row['id'];
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $fileName = 'poster-' . seed_slug((string) $row['title']) . '.svg';
        @file_put_contents($dir . '/' . $fileName, demo_poster((string) $row['title'], (string) ($row['unit_name'] ?? 'SAS'), (string) ($row['color'] ?? '#5eead4')));
        insert_row('announcement_media', [
            'announcement_id' => (int) $row['id'],
            'media_type'      => 'image',
            'file_name'       => 'Announcement poster.svg',
            'file_path'       => 'uploads/announcements/' . (int) $row['id'] . '/' . $fileName,
            'mime_type'       => 'image/svg+xml',
            'file_size'       => (int) @filesize($dir . '/' . $fileName),
            'sort_order'      => 0,
            'created_at'      => $now,
        ]);
        $posters++;
    }
    if ($posters) {
        $log[] = 'Added ' . $posters . ' inline posters to the demo feed.';
    }

    /* ---------------- events ---------------- */
    $events = [
        [0, 'Scholarship application deadline', 7, null, null, null, 'Scholarship Unit, SAS Annex'],
        [1, 'Second semester enrollment', 28, 32, '08:00', '16:30', 'Registrar and program offices'],
        [2, 'Guidance Week 2027', 35, 37, '08:00', '17:00', 'Campus Gymnasium'],
        [4, 'Medical and dental mission', 4, null, '08:00', '15:00', 'Campus Clinic'],
        [6, 'Intramurals tryouts', 10, null, '13:00', '17:00', 'OMSU Lubang Gymnasium'],
        [8, 'Cultural Night auditions', 19, 20, '09:00', '17:00', 'Student Center Stage'],
        [9, 'Organization renewal deadline', 9, null, null, null, 'Student Organization Office'],
        [11, 'New student orientation', 31, null, '08:00', '12:00', 'Campus Gymnasium'],
        [12, 'Scholarship orientation for new grantees', 20, null, '13:00', '15:00', 'SAS Annex Conference Room'],
        [15, 'Campus journalism workshop', 14, 16, '09:00', '16:00', 'AVR, Learning Resource Center'],
        [16, 'Guidance counseling schedule opens', 15, null, '09:00', '15:30', 'Guidance Office'],
    ];
    foreach ($events as $ev) {
        insert_row('events', [
            'announcement_id' => $annIds[$ev[0]],
            'title'           => $ev[1],
            'start_date'      => $day($ev[2]),
            'end_date'        => $ev[3] !== null ? $day($ev[3]) : null,
            'start_time'      => $ev[4],
            'end_time'        => $ev[5],
            'location'        => $ev[6],
            'created_at'      => $now,
        ]);
    }
    $log[] = 'Added ' . count($events) . ' calendar events and deadlines.';

    /* ---------------- review history ---------------- */
    insert_row('announcement_reviews', [
        'announcement_id' => $annIds[14],
        'reviewer_id'     => $userIds['approver'],
        'decision'        => 'returned',
        'comments'        => 'Please clarify whether the certificate is required for all PE classes or only for competitive sports. Add the clinic schedule and the validity period in the body of the announcement.',
        'review_date'     => $stamp(-2),
    ]);
    insert_row('announcement_reviews', [
        'announcement_id' => $annIds[1],
        'reviewer_id'     => $userIds['approver'],
        'decision'        => 'approved',
        'comments'        => 'Verified against the approved academic calendar. You may publish.',
        'review_date'     => $stamp(-7),
    ]);
    insert_row('announcement_reviews', [
        'announcement_id' => $annIds[0],
        'reviewer_id'     => $userIds['approver'],
        'decision'        => 'approved',
        'comments'        => 'Requirements and deadline confirmed with the Scholarship Unit.',
        'review_date'     => $stamp(-3),
    ]);
    insert_row('announcement_reviews', [
        'announcement_id' => $annIds[16],
        'reviewer_id'     => $userIds['approver'],
        'decision'        => 'approved',
        'comments'        => 'Schedule is consistent with the guidance program plan. Publish on the indicated date.',
        'review_date'     => $stamp(-1),
    ]);
    $log[] = 'Recorded review history and decisions.';

    /* ---------------- notifications ---------------- */
    $notes = [
        [$userIds['approver'], '2 announcements are waiting for your review.', 'pending_approvals.php', 'warning', 0, 0],
        [$userIds['approver'], 'Maria Lourdes P. Santos submitted “Second Semester Enrollment Schedule and Registration Reminders” for approval.', 'pending_approvals.php', 'info', 1, -7],
        [$userIds['admin'], 'Weekly digest: 35 published announcements across 11 SAS units.', 'reports.php', 'info', 0, -1],
        [$userIds['registrar'], 'Your announcement “Second Semester Enrollment Schedule and Registration Reminders” was approved.', 'my_announcements.php', 'success', 0, -7],
        [$userIds['medical'], '“Medical Certificate Requirement for PE and Sports Activities” was returned for revision.', 'my_announcements.php', 'warning', 0, -2],
        [$userIds['library'], 'Library hours advisory is now live on the public portal.', 'my_announcements.php', 'success', 1, -3],
        [$userIds['scholarship'], 'Reminder: scholarship application deadline is in 7 days.', 'my_announcements.php', 'warning', 0, 0],
        [$userIds['publication'], 'Your draft “Campus Journalism Workshop Series” has not been submitted.', 'my_announcements.php', 'info', 1, -1],
        [$userIds['sports'], 'Intramurals tryouts are now visible in the public calendar.', 'my_announcements.php', 'success', 1, -7],
        [$userIds['orgs'], 'Your announcement is pending approval by the SAS Coordinator.', 'my_announcements.php', 'info', 0, -1],
    ];
    foreach ($notes as $n) {
        insert_row('notifications', [
            'user_id'    => $n[0],
            'message'    => $n[1],
            'link'       => $n[2],
            'type'       => $n[3],
            'is_read'    => $n[4],
            'created_at' => $stamp($n[5]),
        ]);
    }
    $log[] = 'Queued in-system notifications.';

    /* ---------------- audit trail ---------------- */
    $audits = [
        [$userIds['admin'], 'setup', 'system', null, 'Initialized SAS CMS with 11 units and 8 categories.', -30],
        [$userIds['admin'], 'create', 'user', $userIds['registrar'], 'Created account for Maria Lourdes P. Santos (Registrar).', -29],
        [$userIds['registrar'], 'create', 'announcement', $annIds[1], 'Created “Second Semester Enrollment Schedule and Registration Reminders”.', -8],
        [$userIds['registrar'], 'submit', 'announcement', $annIds[1], 'Submitted enrollment schedule for approval.', -8],
        [$userIds['approver'], 'approve', 'announcement', $annIds[1], 'Approved enrollment schedule for publication.', -7],
        [$userIds['scholarship'], 'create', 'announcement', $annIds[0], 'Created scholarship application announcement.', -3],
        [$userIds['scholarship'], 'submit', 'announcement', $annIds[0], 'Submitted scholarship announcement for approval.', -3],
        [$userIds['approver'], 'approve', 'announcement', $annIds[0], 'Approved scholarship announcement as urgent priority.', -3],
        [$userIds['medical'], 'create', 'announcement', $annIds[14], 'Created medical certificate advisory.', -4],
        [$userIds['approver'], 'return', 'announcement', $annIds[14], 'Returned medical advisory for revision with comments.', -2],
        [$userIds['library'], 'publish', 'announcement', $annIds[3], 'Scheduled library hours advisory.', -3],
        [$userIds['admin'], 'archive', 'announcement', $annIds[17], 'Archived first semester final examination schedule.', -8],
        [$userIds['admin'], 'export', 'report', null, 'Generated announcement summary report for November.', -5],
        [$userIds['orgs'], 'submit', 'announcement', $annIds[13], 'Submitted revised organization accreditation guidelines.', -1],
    ];
    foreach ($audits as $a) {
        insert_row('audit_logs', [
            'user_id'     => $a[0],
            'action'      => $a[1],
            'entity'      => $a[2],
            'entity_id'   => $a[3],
            'description' => $a[4],
            'ip_address'  => '192.168.1.' . random_int(2, 240),
            'created_at'  => $stamp($a[5]),
        ]);
    }
    $log[] = 'Wrote audit trail entries.';

    /* ---------------- system settings ---------------- */
    $settings = [
        'site_tagline'        => 'One official signal for every SAS announcement.',
        'site_intro'          => 'The centralized announcement and information platform of the Student Affairs and Services units of OMSU Lubang Campus.',
        'contact_email'       => 'sas@omsu.edu.ph',
        'contact_phone'       => '(043) 555 0123',
        'campus_address'      => 'Lubang, Occidental Mindoro',
        'admin_can_approve'   => '1',
        'allow_public_archive'=> '1',
        'reports_signatory'   => 'Prof. Ramon C. Aguilar · SAS Coordinator',
        'academic_year'       => 'AY 2026–2027',
    ];
    foreach ($settings as $k => $v) {
        insert_row('settings', ['skey' => $k, 'svalue' => $v]);
    }
    $log[] = 'Applied system settings.';

    return $log;
}
