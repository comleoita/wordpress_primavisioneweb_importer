# Importa da Prima Visione Web

Plugin WordPress che porta in WordPress notizie, pagine, immagini e documenti di un sito scolastico realizzato con **Prima Visione Web**.

Quei siti non hanno un'esportazione: il plugin legge le loro pagine pubbliche e le ricrea, così la scuola può cambiare sito senza ricopiare tutto a mano.

> **Versione beta, senza garanzie.** Prima di usarla fai una copia di sicurezza di WordPress e controlla il risultato prima di pubblicarlo. Usala solo per il sito della tua scuola.

## Come si usa

1. Scarica lo zip dall'[ultima versione](https://github.com/comleoita/wordpress_primavisioneweb_importer/releases/latest) e, senza aprirlo, caricalo in **Plugin → Aggiungi nuovo → Carica plugin**. Poi attivalo.
2. Apri **Strumenti → Prima Visione Web** e scrivi l'indirizzo del vecchio sito.

   ![L'indirizzo del vecchio sito](docs/screenshot-1.png)

3. Guarda che cosa ha trovato e scegli che cosa copiare. Se non cambi nulla, tutto arriva in bozza.

   ![La scelta dei contenuti](docs/screenshot-2.png)

4. Alla fine controlla le bozze e l'elenco di ciò che manca, poi pubblica.

   ![Il risultato](docs/screenshot-3.png)

Finché l'importazione non è finita, il nuovo WordPress deve avere un indirizzo diverso dal vecchio sito, per esempio un dominio provvisorio.

## Che cosa fa

- Le **notizie** diventano articoli; le **pagine** restano pagine, con la stessa gerarchia.
- **Immagini e documenti** entrano nella libreria dei media, compresi quelli firmati (`.p7m`), con testo alternativo e immagine in evidenza.
- I **collegamenti** fra le pagine portano a quelle nuove.
- Lavora a piccoli passi: si può **fermare**, **riprende** dopo un'interruzione e, se la ripeti, **non crea doppioni**.
- **Elenca ciò che manca**: pagine vuote, file spariti, video.
- Si può **annullare**: toglie ciò che ha copiato e tiene ciò che la scuola ha modificato.
- I **vecchi indirizzi** portano alle pagine nuove (rinvio 301), solo se sono pubblicate. Serve che il plugin resti attivo.
- Con il tema [Design Scuole Italia](https://github.com/italia/design-scuole-wordpress-theme) assegna alle notizie la tipologia «Notizie» e la descrizione breve. Attiva il tema **prima** di importare: usa per sé le pagine con certi nomi, come «Didattica» o «Offerta formativa», e se le trova già ne sostituisce l'aspetto.

## Che cosa non fa

- Non copia albo online, amministrazione trasparente, circolari e gli altri servizi che non sono semplici pagine.
- Non copia i video caricati nel vecchio sito e i file di programmi: li segnala.
- Non copia l'aspetto grafico, il menu e la pagina iniziale.
- I video di YouTube e simili diventano collegamenti, così le pagine non caricano cookie di altri siti.
- Quando il vecchio sito dice solo il mese di una notizia, la data è il primo del mese.

## Sicurezza e dati

- Può usarlo solo chi gestisce il sito (`manage_options`).
- Si collega soltanto al vecchio sito e ai server che ne conservano i file, rispetta `robots.txt` per le pagine e fa una pausa fra le richieste. Non invia dati ad altri.
- Rifiuta gli indirizzi di reti interne, anche dopo un rinvio.
- Ciò che scarica è trattato come contenuto di estranei: il testo è ridotto a pochi elementi semplici e i file passano i controlli di WordPress.

Se trovi un problema di sicurezza, segnalalo in privato dalla scheda **Security** del repository.

## Requisiti

WordPress 6.2 o successivo, PHP 8.0 o successivo, MySQL o MariaDB. Finora provato con WordPress 6.7.2, PHP 8.2 e 8.6.

## Per chi sviluppa

```sh
php strumenti/crea-zip.php      # crea dist/importa-prima-visione-web-<versione>.zip
```

Per pubblicare una versione basta caricare la sua etichetta, per esempio `v0.1.0`: GitHub crea lo zip e la release.

Le prove usano un sito inventato e un WordPress vero, da dedicare solo a questo: **cancellano articoli, pagine e file**. Per sicurezza partono solo se il suo `wp-config.php` contiene `define( 'IPVW_SITO_DI_PROVA', true );`.

```sh
composer install
WP_PERCORSO=/percorso/del/wordpress/di/prova composer test
```

| File | Che cosa fa |
|---|---|
| `includes/class-rete.php` | Scarica in modo sicuro |
| `includes/class-html.php` | Corregge la codifica e semplifica l'HTML |
| `includes/class-lettore.php` | Conosce la forma dei siti Prima Visione Web |
| `includes/class-importatore.php` | Porta avanti il lavoro a passi |
| `includes/class-media.php` | Copia immagini e documenti |
| `includes/class-rinvii.php` | Rinvia dai vecchi indirizzi |
| `includes/class-pagina.php` | La pagina in Strumenti |

Filtri disponibili: `ipvw_pausa` (secondi fra due richieste) e `ipvw_massimo_file` (peso massimo di un file, in byte).

## Licenza

[GPL versione 2](LICENSE) o successiva, come WordPress. Il programma è distribuito **senza alcuna garanzia**.

Progetto indipendente: non è fatto, approvato o sostenuto da chi produce Prima Visione Web, il cui nome serve solo a dire quali siti sa leggere.
