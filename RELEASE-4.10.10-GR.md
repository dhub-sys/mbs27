# MyBusiness Company Pages 4.10.10

## Διόρθωση Live preview

- Το Live preview ανοίγει πλέον στο πραγματικό wildcard subdomain της εταιρείας.
- Χρησιμοποιεί την ίδια ροή φόρτωσης Framework, CSS, γραμματοσειρών και εταιρικού header με τη δημόσια εταιρική σελίδα.
- Δεν εμφανίζει το header ή το menu της κεντρικής ιστοσελίδας `mybusiness.gr`.
- Το επιλεγμένο layout εφαρμόζεται μόνο στο υπογεγραμμένο preview request και δεν αποθηκεύεται στην εταιρεία.
- Αν δεν υπάρχει ακόμη εταιρεία, το preview χρησιμοποιεί το απομονωμένο wildcard hostname `preview`.
- Διατηρείται η live-only λειτουργία της 4.10.9, χωρίς video ή modal preview.

Μετά την εγκατάσταση καθαρίστε τις caches του WordPress, του server/CDN και του browser πριν από τη δοκιμή.
