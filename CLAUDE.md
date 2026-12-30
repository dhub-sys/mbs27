# MyBusiness Company Pages: οδηγός για το Claude Code

WordPress/WooCommerce plugin (PHP 8.0+, WP 6.4+) που λειτουργεί ως SaaS: οι πελάτες αγοράζουν πακέτο αδειών και φτιάχνουν εταιρικές σελίδες σε wildcard subdomains (`*.mybusiness.gr`) με YOOtheme Pro templates και έγγραφα ΓΕΜΗ. Τρέχουσα έκδοση: **4.11.30**. Γλώσσα UI, τεκμηρίωσης και συνεννόησης: **ελληνικά**.

## Αρχιτεκτονική

- `mybusiness-company-pages.php`: bootstrap, `MBCP_VERSION`.
- `includes/class-mbcp-content.php`: CPTs `mbcp_company` και `mbcp_filing`, όλα τα δημόσια shortcodes `mb_company_*`.
- `includes/class-mbcp-dashboard.php`: όλες οι ενέργειες του Panel περνούν από τη `handle_actions()` (POST `mbcp_action` + nonce). Περιέχει επίσης create/update company, uploads, κάδο και τους helpers `completion()` και `compare_labels()`.
- `includes/class-mbcp-auth.php`: login + email OTP + Turnstile. Οι πελάτες δεν μπαίνουν ποτέ στο `/wp-admin`.
- `includes/class-mbcp-subdomains.php`: hostname → εταιρεία, κανονικοποίηση asset URLs, υπογεγραμμένα Live preview URLs.
- `includes/class-mbcp-woocommerce.php`: πακέτα, Agency Pro slider, άδειες, upgrades pro-rata.
- `includes/class-mbcp-push.php`: Web Push (VAPID, χωρίς payload) για την ομάδα υποστήριξης· service worker στο `/?mbcp_push_sw=1`, συνδρομές σε user meta `_mbcp_push_subscriptions`.
- `includes/class-mbcp-support-hours.php`: ωράριο υποστήριξης ανά ημέρα και αργίες (ρυθμίσεις `support_hours_enabled`, `support_hours`, `support_holidays`) και η ένδειξη online/εκτός ωραρίου.
- `includes/class-mbcp-lifecycle.php`: λήξη ετήσιου πακέτου (εταιρείες στον κάδο για 30 ημέρες, meta `_mbcp_trashed_reason = package_expired`) και αυτόματη επαναφορά με την ανανέωση· χειρισμός refund (`order_refunded`). Οι άδειες καταναλώνονται μόνο μέσω `MBCP_WooCommerce::consume_credit()`. Ανανέωση (`start_package_renewal`) και αίτημα επιστροφής (`submit_refund_request`, ticket μέσω `MBCP_Tickets::open_ticket()`) βρίσκονται στο `class-mbcp-woocommerce.php`. Το `sync_user()` καλείται στο Panel, στα subdomains και μετά από αλλαγές του admin.
- `includes/class-mbcp-tickets.php`, `class-mbcp-notifications.php`, `class-mbcp-demo.php`, `class-mbcp-admin.php`, `class-mbcp-changelog.php`.
- `templates/dashboard.php`: όλο το UI του standalone Panel (ένα μεγάλο αρχείο, πολλές γραμμές είναι πολύ μακριές).
- `assets/dashboard.js` και `assets/dashboard.css`: JS και CSS του Panel.
- Δεδομένα: post/user meta με πρόθεμα `_mbcp_`, χωρίς custom πίνακες. Ιδιοκτησία εταιρείας = `post_author`.

## Συμβάσεις σε κάθε έκδοση (υποχρεωτικές)

1. Bump στο header `Version:` και στο `MBCP_VERSION` του `mybusiness-company-pages.php`.
2. Νέα εγγραφή **στην κορυφή** του πίνακα στο `includes/class-mbcp-changelog.php`.
3. Νέο αρχείο `RELEASE-x.y.z-GR.md`.
4. Νέα εισαγωγική παράγραφος στην κορυφή του `README.md` και του `DOCUMENTATION-GR.md` (αλλάζει και ο τίτλος `# MyBusiness Company Pages x.y.z`).
5. Νέα shortcodes: γραμμή στον πίνακα του `DOCUMENTATION-GR.md` και στον πίνακα του `class-mbcp-admin.php`.
6. CSS: νέο μπλοκ **στο τέλος** του `dashboard.css` με σχόλιο `/* x.y.z: ... */`. Τα παλιά μπλοκ δεν αλλάζουν· γίνονται override με ίση ή μεγαλύτερη specificity.
7. Assets: τα CSS/JS φορτώνονται με `MBCP_Plugin::asset_version( 'assets/…' )` (έκδοση + filemtime), ποτέ σκέτο `MBCP_VERSION`.
8. Έλεγχος: `php -l` σε κάθε PHP αρχείο που αλλάζει και `node --check assets/dashboard.js`.

## Παγίδες που έχουμε ήδη βρει

- **Sticky σε κινητά και tablets:** μην βάζεις `overflow-x:hidden` σε προγόνους sticky στοιχείων (`.mbcp-app`, `.mbcp-manager-main`, `.mbcp-workspace`), γιατί ακυρώνει το `position:sticky`. Χρησιμοποίησε `overflow-x:clip` (4.10.17).
- **Sticky offsets:** CSS variables `--mbcp-sticky-offset` (ύψος demo banner: 52px, ή 58px έως 655px) και `--mbcp-appbar-h` (64px έως 820px, αλλιώς 0).
- **Ποσοστό ολοκλήρωσης:** μοναδική πηγή στον server η `MBCP_Dashboard::completion()` / `completion_checks()`. Οι ίδιοι έλεγχοι υπάρχουν στο JS (`updateProgress` στο `dashboard.js`) και **πρέπει να μένουν συγχρονισμένοι**. Το καταστατικό είναι προαιρετικό (από 4.11.6): δεν απαιτείται για δημοσίευση και δεν μετρά στο ποσοστό. Στο demo εξαιρείται και το λογότυπο.
- **Ταξινόμηση ελληνικών:** χρησιμοποίησε `MBCP_Dashboard::compare_labels()`, που δουλεύει με ή χωρίς `intl`/`mbstring`.
- **Layouts:** η επιλογή γίνεται στο βήμα 4 της επεξεργασίας, όχι στη δημιουργία. Χωρίς αποθηκευμένο έγκυρο layout η εταιρεία δεν δημοσιεύεται.
- **YOOtheme Description List:** τα items του element είναι στατικά. Γι' αυτό τα shortcodes παράγουν το ίδιο markup (`uk-list`, `el-item`, `el-title`, `el-meta`, `el-content`) και μπαίνουν σε Text element. Μελλοντική ιδέα: custom YOOtheme dynamic source για τα μέλη.
- **Breakpoints:** ≤820px drawer sidebar + μπλε sticky app bar· touch tablets 821–1400px (`hover:none` + `pointer:coarse`) μόνιμο sidebar με σύμπτυξη· ≤760px τα βήματα δείχνουν μόνο αριθμούς.
- **Brand color:** `#3a83f7` (hover `#176be9`). Γραμματοσειρά Panel: Geom/Geologica.

## Πριν το production

Έλεγχος σε πραγματικό iPhone/iPad (Safari) και Android για sticky και drawer, δοκιμή OTP email, και εξαίρεση του Company Dashboard από full-page cache.
