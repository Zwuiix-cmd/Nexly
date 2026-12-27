<?php

declare(strict_types=1);

use pocketmine\Server;

/** Monotonic game time for block queues. World time can be frozen or changed with /time. */
final class TickServer extends Server
{
	public int $tick = 0;
	public function __construct() {}
	public function getTick() : int { return $this->tick; }
}
