# Εγκατάσταση

## Προαπαιτούμενα

| Απαίτηση | Ελάχιστη τιμή / σημείωση |
|----------|---------------------------|
| WordPress | 6.0+ |
| PHP | 8.1+ |
| Επέκταση PHP **`zip`** | Υποχρεωτική για δημιουργία/ανάγνωση `.xlsx` και `.docx` — ενεργοποιήστε `extension=zip` στο `php.ini` |
| Composer | Για εγκατάσταση εξαρτήσεων στο φάκελο του plugin (`vendor/`) |
| Σύνδεση χρηστών | Το chat λειτουργεί για **συνδεδεμένους** χρήστες· για Ultimate Member ή άλλο membership το φίλτρο `inventio_um_ai_chat_user_can_chat` μπορεί να περιορίσει πρόσβαση |

## Μέθοδος Α — Αποθετήριο + Composer στον server

1. Clone ή αντιγραφή του φακέλου `inventio-um-ai-chat` κάτω από `wp-content/plugins/`.
2. Από τη **ρίζα του plugin** (όπου βρίσκεται το `composer.json`):
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
3. Ενεργοποίηση από **Πρόσθετα** στο WordPress.

Αν λείπει το `vendor/autoload.php`, το plugin φορτώνει τις βιβλιοθήκες μέσω Composer — χωρίς `vendor` τα PDF/Excel/Word και μέρη του RAG δεν θα λειτουργούν.

## Μέθοδος Β — Zip χωρίς Composer στον server (προτεινόμενο για production)

Στο **Windows**, από το plugin root:

```powershell
.\scripts\build-release.ps1
```

Το script:

- Εντοπίζει `php.exe` (PATH ή μεταβλητή `INVENTIO_PHP`)
- Τρέχει `composer install` αν υπάρχει `composer` ή `composer.phar`
- Παράγει zip στο `dist/` με **ολόκληρο το plugin συμπεριλαμβανομένου του `vendor/`**

Ανέβασε το zip μέσω **Πρόσθετα → Προσθήκη νέου → Ανέβασμα** ή αποσυμπίλησε στο `wp-content/plugins/`.

## PHP στο Local (Flywheel / Local WP)

- Στο template `php.ini` που χρησιμοποιεί το Local, βεβαιωθείτε ότι είναι φορτωμένο το `extension=php_zip.dll` (Windows).
- Για μεγάλα αιτήματα agent ή εξαγωγές: επαρκές `max_execution_time` και `memory_limit` (π.χ. 256M+) — βλ. [Αντιμετώπιση προβλημάτων](troubleshooting.md).

## Μετά την εγκατάσταση

1. **Ρυθμίσεις → Inventio AI Chat** — API keys και μοντέλα ([λεπτομέρειες](configuration.md)).
2. Δημιουργία σελίδας με shortcode `[inventio_ai_chat]`.
3. (Προαιρετικά) **Ρυθμίσεις → Inventio AI Chat → Knowledge base** ή το αντίστοιχο admin για ανέβασμα εγγράφων RAG — εξαρτάται από την έκδοση του UI γνώσης.
