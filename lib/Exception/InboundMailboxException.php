<?php

declare(strict_types=1);

namespace OCA\FlzRecruitment\Exception;

use RuntimeException;

/** Technischer Empfangsfehler eines Bewerbungspostfachs; enthält niemals Zugangsdaten oder Mailinhalte. */
final class InboundMailboxException extends RuntimeException {
}
