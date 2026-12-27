<?php
/**
 * @package ImportaPVW
 */

namespace ImportaPVW;

defined( 'ABSPATH' ) || exit;

/** Un problema da raccontare a chi usa il plugin: il messaggio è già scritto per essere letto. */
class Errore extends \RuntimeException {

	/** Il sito non ha risposto o è in difficoltà: riprovare più tardi può bastare. */
	const PASSEGGERO = 1;

	const DEFINITIVO = 2;

	public function __construct( string $messaggio, int $tipo = self::DEFINITIVO ) {
		parent::__construct( $messaggio, $tipo );
	}

	public function passeggero(): bool {
		return self::PASSEGGERO === $this->getCode();
	}
}
