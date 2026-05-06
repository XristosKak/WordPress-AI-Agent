# Inventio UM AI Chat — WordPress plugin

Πρόσθετο WordPress για **chat με ιστορικό ανά χρήστη**, σύνδεση με **[OpenRouter](https://openrouter.ai/)** ή **[Cursor Cloud Agents API](https://cursor.com/)**, προαιρετικός **agent με εργαλεία** (εξαγωγή αρχείων, παρουσιάσεις), **RAG** (βάση γνώσης από έγγραφα), και **λήψη PDF / Word / Excel** από την τελευταία απάντηση.

**Απαιτήσεις:** WordPress ≥ 6.0, PHP ≥ 8.1, επέκταση **`zip`** στο PHP (για `.docx` / `.xlsx`).

---

## Γρήγορη εγκατάσταση

1. Αντιγράψτε το φάκελο `inventio-um-ai-chat` στο `wp-content/plugins/`.
2. Στη ρίζα του plugin εκτελέστε:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
3. Ενεργοποιήστε το πρόσθετο από το **Πρόσθετα** στο wp-admin.
4. Μεταβείτε στο **Ρυθμίσεις → Inventio AI Chat** και συμπληρώστε API keys / μοντέλα (δείτε [Ρύθμιση](docs/configuration.md)).
5. Τοποθετήστε το shortcode σε σελίδα ή άρθρο:
   ```text
   [inventio_ai_chat]
   ```
   Προαιρετικά:
   ```text
   [inventio_ai_chat height="min(70vh, 640px)" class="my-chat-wrap"]
   ```

**Εγκατάσταση χωρίς Composer στον server:** χρησιμοποιήστε το `scripts/build-release.ps1` (Windows) για να δημιουργηθεί zip με έτοιμο φάκελο `vendor/` — λεπτομέρειες στο [Εγκατάσταση](docs/installation.md).

---

## Δυνατότητες

| Περιοχή | Περιγραφή |
|--------|------------|
| **Πάροχος** | OpenRouter (chat + embeddings + vision) ή Cursor Agents |
| **Ιστορικό** | Συνομιλίες και μηνύματα ανά συνδεδεμένο χρήστη (πίνακες DB) |
| **Εργασία (task)** | `general`, `documents`, `finance`, `programming` — διαφορετικά μοντέλα ανά ρύθμιση |
| **Συνημμένα** | Εικόνες, PDF, Office στο μήνυμα — εξαγωγή κειμένου / vision όπου υποστηρίζεται |
| **Agent** | Εργαλεία: εξαγωγή Office στο `uploads`, δημιουργία παρουσίασης (PhpPresentation) |
| **RAG** | Ανέβασμα εγγράφων στη βάση γνώσης, chunks + embeddings, ανάκτηση στο prompt |
| **Εξαγωγή** | Κουμπιά λήψης τελευταίας απάντησης ως PDF, Word, Excel (μέσω REST + PhpWord / PhpSpreadsheet / Dompdf) |

---

## Τεκμηρίωση

| Έγγραφο | Περιεχόμενο |
|---------|-------------|
| [docs/README.md](docs/README.md) | Ευρετήριο τεκμηρίωσης |
| [docs/installation.md](docs/installation.md) | Εγκατάσταση, Composer, zip release, απαιτήσεις διακομιστή |
| [docs/configuration.md](docs/configuration.md) | Όλες οι ρυθμίσεις wp-admin, μοντέλα, RAG, agent |
| [docs/rest-api.md](docs/rest-api.md) | REST namespace, endpoints, μορφές αιτημάτων |
| [docs/rag-and-attachments.md](docs/rag-and-attachments.md) | RAG, συνημμένα chat, εξαγωγή κειμένου από αρχεία |
| [docs/troubleshooting.md](docs/troubleshooting.md) | Συχνά σφάλματα (HTTP 500, Excel/Word, JSON, timeouts) |
| [docs/development.md](docs/development.md) | Δομή κώδικα, hooks/filters, build |

---

## Σύντομο API / REST

Βάση URL (αντικαταστήστε με το site σας):

```text
/wp-json/inventio-um-ai/v1/
```

Όλα τα endpoints απαιτούν **σύνδεση χρήστη** και κεφαλίδα **`X-WP-Nonce`** με nonce του REST (`wp_create_nonce('wp_rest')`). Λεπτομέρειες: [docs/rest-api.md](docs/rest-api.md).

---

## Άδεια χρήσης

GPL-2.0-or-later (όπως το WordPress).

---

## Σύνδεσμοι

- Αποθετήριο: [Openroute-wp-agent](https://github.com/XristosKak/Openroute-wp-agent) (GitHub)
- OpenRouter: [openrouter.ai](https://openrouter.ai/)

---

**Συγγραφή / συντήρηση:** Inventio · για υποστήριξη χρηστών δείτε πρώτα το [Αντιμετώπιση προβλημάτων](docs/troubleshooting.md).
