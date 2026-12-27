/* Fa avanzare il lavoro mentre la pagina è aperta e mostra a che punto è. */
( function () {
	const lavoro = document.getElementById( 'ipvw-lavoro' );
	if ( ! lavoro ) {
		return;
	}
	const testo = document.getElementById( 'ipvw-testo' );
	const barra = document.getElementById( 'ipvw-barra' );
	const dettaglio = document.getElementById( 'ipvw-dettaglio' );
	let errori = 0;

	function scrivi( elemento, valore ) {
		if ( elemento.textContent !== valore ) {
			elemento.textContent = valore;
		}
	}

	async function avanza() {
		try {
			const risposta = await fetch( window.ipvw.url, {
				method: 'POST',
				credentials: 'same-origin',
				body: new URLSearchParams( { action: 'ipvw_avanza', _ajax_nonce: window.ipvw.nonce } ),
			} );
			if ( risposta.status === 403 ) {
				// La sessione è scaduta: WordPress chiederà di entrare di nuovo.
				window.location.reload();
				return;
			}
			const { data } = await risposta.json();
			errori = 0;
			if ( ! data.inCorso ) {
				window.location.reload();
				return;
			}
			scrivi( testo, data.testo );
			scrivi( dettaglio, data.dettaglio );
			if ( data.percento === null ) {
				barra.removeAttribute( 'value' );
			} else {
				barra.value = data.percento;
			}
			window.setTimeout( avanza, 300 );
		} catch ( e ) {
			// Il server può interrompere una richiesta lunga: si riprova, sempre più piano.
			errori++;
			if ( errori > 2 ) {
				scrivi( dettaglio, 'Il server non risponde. Riprovo fra poco…' );
			}
			window.setTimeout( avanza, Math.min( 60000, 2000 * Math.pow( 2, errori ) ) );
		}
	}
	avanza();
}() );
