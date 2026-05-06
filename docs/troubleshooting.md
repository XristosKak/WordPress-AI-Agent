# Αντιμετώπιση προβλημάτων

## HTTP 500 ή μη έγκυρο JSON στο frontend

**Συμπτώματα:** Γενικό μήνυμα σφάλματος στο chat, ή «Μη έγκυρη απάντηση JSON».

**Αιτίες:**

- Προειδοποίηση/σφάλμα PHP **πριν** το σώμα JSON (`display_errors = On` στο Local εκτυπώνει HTML πριν το JSON).
- Λήξη χρόνου PHP/nginx κατά τον agent ή μεγάλα συνημμένα.

**Ενέργειες:**

1. Ελέγξτε **Site Logs / PHP error log** στο Local ή `wp-content/debug.log` με `WP_DEBUG_LOG`.
2. Σε παραγωγή κρατήστε **`display_errors = Off`** και **`log_errors = On`**.
3. Αυξήστε **`max_execution_time`** / **`memory_limit`** αν χρειάζεται.
4. Με ενεργό agent, το plugin προσπαθεί να θέσει μεγαλύτερο όριο χρόνου για μακρά αιτήματα OpenRouter.

---

## Word (.docx) δεν ανοίγει ή είναι κενό

**Δεν ανοίγει / corrupt:** συχνά λόγω ειδικών χαρακτήρων στο κείμενο — το plugin καθαρίζει OOXML και ενεργοποιεί escaping στο PhpWord.

**Κενό αρχείο:** είχε παρατηρηθεί όταν το REST έκανε **`sanitize_textarea_field`** που αφαιρούσε ακολουθίες `%xx` — η ροή εξαγωγής έχει χαλαρώσει· αν συμβαίνει ακόμα, ελέγξτε ότι το κείμενο δεν είναι κενό μετά το strip tags.

**Απαίτηση:** επέκταση PHP **`zip`**.

---

## PhpSpreadsheet — `CalculationException` / Cell.php

Σε μεγάλα Excel με πολύπλοκους τύπους, ο επαναϋπολογισμός τύπων στο `rangeToArray(..., true)` προκαλούσε σφάλμα.

**Λύση στο plugin:** `calculateFormulas = false` και `setReadDataOnly(true)` κατά την εξαγωγή κειμένου από Excel.

---

## `mb_detect_encoding` — `Windows-1253` invalid

Σε PHP 8.2+ το όνομα **`Windows-1253`** δεν είναι έγκυρο στη λίστα κωδικοποιήσεων.

**Λύση:** χρήση **`CP1253`** και φιλτράρισμα με `mb_list_encodings()`.

---

## `preg_replace` — surrogate στο regex (PCRE2)

Τα patterns με `\x{D800}-\x{DFFF}` απορρίπτονται από το PCRE2.

**Λύση:** αφαίρεση surrogate από το regex· τα έγκυρα UTF-8 strings δεν περιέχουν surrogates.

---

## Timeouts με agent ή διπλές εξαγωγές

- Μειώστε τα βήματα agent ή το μέγεθος αιτήματος.
- Αυξήστε όρια PHP και (αν υπάρχει) **nginx** `fastcgi_read_timeout`.
- Το endpoint εξαγωγής ορίζει υψηλότερο όριο χρόνου και μνήμης για τη δημιουργία αρχείων.

---

## Cursor / OpenRouter κλειδιά

- **401/403 από OpenRouter:** έλεγχος κλειδιού, υπολοίπου credits, και ότι τα μοντέλα υπάρχουν στο λογαριασμό.
- **Cursor:** έλεγχος repo URL και ότι το Agents API είναι ενεργό για το κλειδί.
