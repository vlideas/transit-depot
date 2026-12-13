=== Transit Depot ===
Contributors: vlideas
Tags: warehouse, inventory, logistics
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Registro operativo locale per un deposito di transito. Primo prototipo funzionante, non ancora pubblicato né verificato da WordPress.org.

== Description ==
Ricevimento manuale, ubicazione dei buoni, quantità HOLD separata, partenze per destinazione, assegnazioni parziali, conferma carico e rimanenze. Registro locale con storico delle rettifiche ed export/import CSV completo con anteprima e conferma su registro vuoto.

Nessuna telemetria, richiesta di rete, pagamento o servizio esterno. Il locale non scade e non richiede una licenza a pagamento.
Cloud Pro: ipotesi futura a 99 euro/mese per sede, NON disponibile. Nessun acquisto possibile. Migrazione Pro e cloud non implementati.

== Languages ==
UI operativa e messaggi IT/EN tramite catalogo locale incluso. Lingua automatica dal profilo WordPress (altrimenti sito), con fallback italiano per le altre lingue. Selettore personale nella schermata operativa: Italiano, English o lingua WordPress. Nessuna traduzione di note, dati, ID o CSV. Nessuna chiamata esterna.

== Installation ==
1. Installa la cartella transit-depot in wp-content/plugins o carica lo ZIP locale.
2. Attiva su un singolo sito WordPress, non con attivazione di rete.
3. Apri Transit Depot nel menu amministrativo oppure crea una pagina con [transit_depot].
4. Accedi con un amministratore o un utente con ruolo Operatore Transit Depot.
5. Escludi esplicitamente la pagina operativa da cache/CDN; non usarla come pagina pubblica con inventario indicizzato.

== Usage ==
Crea un ID con riferimento, destinazione, atteso e ubicazione. Non viene ancora creata giacenza. Apri Movimenti e rettifiche per ricevere quantità buone e danneggiate. I danni restano in HOLD, mai disponibili all’assegnazione.
Apri una partenza con lo stesso codice destinazione; assegna solo i buoni liberi. L’assegnazione indica il nuovo totale per quella riga, non un incremento. Zero disassegna.
Conta il carico fisicamente, inserisci l’effettivo per ogni ID, aggiungi una nota e conferma. La partenza chiusa non è ricaricabile. I non caricati tornano disponibili per una nuova partenza. Zero su tutte le righe chiude senza spedire, conservando lo storico.
Gli arrivi sono incrementi; le rettifiche sono nuovi totali con motivo obbligatorio. Le quantità partite non si riscrivono. L’amministratore può sbloccare HOLD con motivo, l’operatore no.

== Limits ==
Un deposito, inserimento manuale, colli interi. Un ID può rappresentare un singolo collo (quantità 1) oppure un lotto omogeneo con stessa destinazione/ubicazione. Non distingue seriali all’interno di un lotto. Non usare lotti misti.
Niente import di fogli generici CSV/XLSX, merge, foto, etichette/PDF, scansione camera, TMS/API, dogana o offline. Solo l’amministratore importa CSV completi di Transit Depot su registro completamente vuoto, con anteprima validata e conferma separata: massimo 2 MiB e 5000 eventi. Nessuna sovrascrittura o duplicazione di un registro attivo. Anteprima privata locale valida 15 minuti. Conserva un backup WordPress/database: il CSV non ripristina utenti, ruoli o impostazioni. Gli ID operatori originali possono corrispondere ad utenti diversi su un altro sito; verificare la provenienza del CSV, non certificata dal controllo di coerenza.
Il primo giro locale è collaudato soltanto sul runtime documentato nel README tecnico. Nessuna compatibilità generalizzata dichiarata. Nessun Plugin Check o collaudo con merci reali effettuato. Collaudare e predisporre backup prima di affidargli operazioni reali.

== Data and permissions ==
Una tabella locale {prefix}transit_depot contiene l’unico registro del sito, incluso storico con ID utente WordPress e orari UTC. Gli eventi sono conservati senza cancellazione automatica; minimizzare dati personali nei riferimenti e motivi.
Disattivazione e cancellazione dei file del plugin non eliminano il registro né i permessi creati. Per cancellazione dati esplicita, l’amministratore deve esportare/archiviare secondo le proprie necessità e rimuovere la tabella e i ruoli/capability via amministrazione tecnica. Nessuna cancellazione automatica distruttiva.
I ruoli con td_operate possono leggere ed esportare tutto il deposito. Non esiste segregazione per cliente. td_release_hold consente lo sblocco e le rettifiche che riducono HOLD. I permessi non equivalgono a una firma legale.

== Source code ==
PHP leggibile: transit-depot.php, includes/class-ledger.php, includes/class-store.php, includes/class-exchange.php, includes/class-app.php, includes/class-i18n.php.
CSS leggibile: assets/app.css. Nessuna build, dipendenza esterna o codice minificato richiesto.
GPL versione 2 o successiva; testo GPLv2 incluso in LICENSE.


== Changelog ==
= 0.3.0 =
Interfaccia IT/EN reale, catalogo locale completo dei messaggi applicativi, lingua WordPress e preferenza personale protetta da nonce. Dati ed eventi invariati.

= 0.2.0 =
Import CSV completo riservato agli amministratori, preview privata e conferma atomica solo su registro vuoto. Validazione integrale rigiocando lo storico. Nessun merge o ripristino parziale.
