=== Importa da Prima Visione Web ===
Contributors: comleoita
Tags: scuola, importazione, migrazione, prima visione web, school
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Porta in WordPress notizie, pagine, immagini e documenti di un sito scolastico realizzato con Prima Visione Web.

== Description ==

I siti realizzati con Prima Visione Web non hanno un'esportazione. Questo plugin legge le loro pagine pubbliche e le ricrea in WordPress, così la scuola può cambiare sito senza ricopiare tutto a mano.

**Versione beta, senza garanzie.** Prima di usarla fai una copia di sicurezza di WordPress e controlla il risultato prima di pubblicarlo.

= Che cosa fa =

* Le notizie diventano articoli e le pagine restano pagine, con la stessa gerarchia.
* Immagini e documenti entrano nella libreria dei media, compresi i documenti firmati (.p7m).
* I collegamenti fra le pagine portano a quelle nuove.
* Salva tutto in bozza, se non scegli diversamente. Le bozze si pubblicano anche tutte insieme.
* Mostra a che punto è, si può fermare e riprende dopo un'interruzione.
* Se la ripeti non crea doppioni.
* Elenca ciò che manca: pagine vuote, file spariti, video troppo pesanti.
* Si può annullare: toglie ciò che ha copiato e tiene ciò che la scuola ha modificato.
* I vecchi indirizzi portano alle pagine nuove (rinvio 301), quando sono pubblicate.
* Con il tema Design Scuole Italia assegna alle notizie la tipologia e la descrizione breve.

= Che cosa non fa =

* Non copia l'albo online, l'amministrazione trasparente, le circolari e i servizi che non sono semplici pagine: robots.txt del vecchio sito esclude l'albo, e gli altri hanno obblighi di legge propri.
* Non copia i video caricati nel vecchio sito e i file di programmi: li segnala.
* Non copia l'aspetto grafico, il menu e la pagina iniziale.
* I video di YouTube e simili diventano collegamenti, così le pagine non caricano cookie di altri siti.

= Quali dati escono =

Il plugin si collega soltanto al vecchio sito che indichi e ai server che ne conservano immagini e documenti. Non invia dati a chi lo ha scritto né ad altri servizi.

Usalo solo per un sito della tua scuola. Il plugin è indipendente: non è fatto, approvato o sostenuto da chi produce Prima Visione Web, il cui nome serve solo a dire quali siti sa leggere.

== Installation ==

1. In WordPress apri Plugin, Aggiungi nuovo, Carica plugin e scegli il file zip.
2. Attiva il plugin.
3. Apri Strumenti, Prima Visione Web e scrivi l'indirizzo del vecchio sito.

Il nuovo WordPress deve avere un indirizzo diverso dal vecchio sito finché l'importazione non è finita, per esempio un dominio provvisorio.

== Frequently Asked Questions ==

= Uso il tema Design Scuole Italia: che cosa cambia? =

Attiva il tema prima di importare. Il tema usa per sé le pagine con certi nomi, come «Didattica» o «Offerta formativa», e se le trova già ne sostituisce l'aspetto.

= Quanto dura? =

Dipende da quanti documenti ci sono. Un sito piccolo richiede qualche minuto, uno con migliaia di documenti anche ore. Lascia aperta la pagina: se la chiudi prosegue piano con le visite al sito.

= Il vecchio sito viene modificato? =

No. Il plugin legge soltanto, con una piccola pausa fra una richiesta e l'altra.

= I vecchi indirizzi funzionano ancora? =

Sì, quando WordPress prende il dominio del vecchio sito e il plugin resta attivo. Serve una struttura leggibile dei permalink (Impostazioni, Permalink).

= Che cosa succede se tolgo il plugin? =

I contenuti copiati restano. Smettono di funzionare i rinvii dai vecchi indirizzi.

= Perché alcune notizie hanno la data del primo del mese? =

L'archivio del vecchio sito dice solo il mese. Il giorno si conosce soltanto se l'ultima modifica cade in quel mese.

== Screenshots ==

1. Si comincia dall'indirizzo del vecchio sito.
2. Si sceglie che cosa copiare.
3. Il risultato e ciò che resta da controllare.

== Changelog ==

= 0.1.0 =
* Prima versione, beta.
