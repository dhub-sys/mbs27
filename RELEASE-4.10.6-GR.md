# MyBusiness Company Pages 4.10.6

## Preview layouts

- Το preview URL χρησιμοποιεί το ίδιο ακριβώς scheme και hostname με το Panel.
- Το `X-Frame-Options` αφαιρείται μόνο από έγκυρες, nonce-protected preview αποκρίσεις.
- Το preview περιορίζεται με `Content-Security-Policy: frame-ancestors 'self'`.
- Οι κανονικές εταιρικές σελίδες και το υπόλοιπο site δεν αλλάζουν πολιτική ενσωμάτωσης.

## Turnstile

- Μετακινήθηκε μετά τα πεδία της φόρμας και πριν από το κουμπί υποβολής.
- Άλλαξε από compact τετράγωνη μορφή σε normal οριζόντια μορφή.
- Η ίδια διάταξη εφαρμόζεται σε login, OTP, ανάκτηση πρόσβασης και demo.
