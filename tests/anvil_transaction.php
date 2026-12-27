<?php

/*
 * Anvil transaction checks using PocketMine inventory and experience events.
 * Usage: php tests/anvil_transaction.php
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Anvil\AnvilTransaction;
use pocketmine\block\inventory\AnvilInventory;
use pocketmine\entity\AttributeMap;
use pocketmine\entity\ExperienceManager;
use pocketmine\event\EventPriority;
use pocketmine\event\HandlerListManager;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\player\PlayerExperienceChangeEvent;
use pocketmine\event\RegisteredListener;
use pocketmine\inventory\CallbackInventoryListener;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\PlayerCursorInventory;
use pocketmine\inventory\PlayerInventory;
use pocketmine\inventory\SimpleInventory;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\inventory\transaction\TransactionCancelledException;
use pocketmine\inventory\transaction\TransactionValidationException;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\timings\TimingsHandler;
use pocketmine\world\Position;

final class AnvilTestPlayer extends Player{
	public bool $creative = false;
	public bool $spectator = false;

	public function __construct(){
		$this->attributeMap = new AttributeMap();
		$this->inventory = new PlayerInventory($this);
		$this->cursorInventory = new PlayerCursorInventory($this);
		$this->xpManager = new ExperienceManager($this);
	}

	public function setTestWindow(?Inventory $window) : void{
		$this->currentWindow = $window;
	}

	public function hasFiniteResources() : bool{
		return !$this->creative;
	}

	public function isSpectator() : bool{
		return $this->spectator;
	}

	public function __destruct(){
	}
}

final class AnvilTestPlugin extends PluginBase{
}

$failures = 0;
function check(string $label, mixed $expected, mixed $actual) : void{
	global $failures;
	if($expected !== $actual){
		$failures++;
		echo "FAIL $label: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . PHP_EOL;
	}
}

function requireException(string $label, string $type, Closure $operation) : void{
	try{
		$operation();
		check($label, $type, "no exception");
	}catch(Throwable $e){
		check($label, true, $e instanceof $type);
	}
}

/** @return array{AnvilTestPlayer, AnvilInventory} */
function fixture(int $xp = 12) : array{
	$player = new AnvilTestPlayer();
	$player->getXpManager()->setXpAndProgressNoEvent($xp, 0.5);
	$anvil = new AnvilInventory(new Position(0, 0, 0, null));
	$player->setTestWindow($anvil);
	$anvil->setItem(AnvilInventory::SLOT_INPUT, VanillaItems::DIAMOND_SWORD()->setDamage(1000));
	$anvil->setItem(AnvilInventory::SLOT_MATERIAL, VanillaItems::DIAMOND()->setCount(10));
	return [$player, $anvil];
}

function withListener(string $event, Closure $listener, Closure $operation) : void{
	$handlers = HandlerListManager::global()->getListFor($event);
	$plugin = (new ReflectionClass(AnvilTestPlugin::class))->newInstanceWithoutConstructor();
	$entry = new RegisteredListener($listener, EventPriority::NORMAL, $plugin, false, new TimingsHandler("Anvil test"));
	$handlers->register($entry);
	try{
		$operation();
	}finally{
		$handlers->unregister($entry);
	}
}

[$player, $anvil] = fixture();
[$other] = fixture(20);
$transaction = new AnvilTransaction($player, $anvil, [[$player->getCursorInventory(), 0, 1]], "Blade");
$transaction->validate();
check("three authoritative actions", 3, count($transaction->getActions()));
check("both affected inventories are available for syncing", 2, count($transaction->getInventories()));
withListener(InventoryTransactionEvent::class, function(InventoryTransactionEvent $event) use ($transaction, $player) : void{
	check("inventory event exposes transaction", $transaction, $event->getTransaction());
	check("XP not charged before inventory event", 12, $player->getXpManager()->getXpLevel());
}, function() use ($transaction, $player) : void{
	withListener(PlayerExperienceChangeEvent::class, function(PlayerExperienceChangeEvent $event) use ($player) : void{
		check("XP event identifies source player", $player, $event->getEntity());
		check("XP event has full debit", 8, $event->getNewLevel());
	}, fn() => $transaction->execute());
});
check("transaction executed", true, $transaction->hasExecuted());
check("anvil input consumed", true, $anvil->getItem(AnvilInventory::SLOT_INPUT)->isNull());
check("server consumes only needed material", 7, $anvil->getItem(AnvilInventory::SLOT_MATERIAL)->getCount());
check("server creates the renamed item", "Blade", $player->getCursorInventory()->getItem(0)->getCustomName());
check("server creates the repaired item", 0, $player->getCursorInventory()->getItem(0)->getDamage());
check("source paid actual levels", 8, $player->getXpManager()->getXpLevel());
check("level debit preserves progress", 0.5, $player->getXpManager()->getXpProgress());
check("another player was not charged", 20, $other->getXpManager()->getXpLevel());
requireException("repeated transaction", TransactionValidationException::class, fn() => $transaction->execute());

[$player, $anvil] = fixture();
$transaction = new AnvilTransaction($player, $anvil, [[$player->getInventory(), 3, 1]]);
withListener(InventoryTransactionEvent::class, fn(InventoryTransactionEvent $event) => $event->cancel(), function() use ($transaction) : void{
	requireException("inventory event cancellation", TransactionCancelledException::class, fn() => $transaction->execute());
});
check("inventory cancellation preserves input", 1000, $anvil->getItem(AnvilInventory::SLOT_INPUT)->getDamage());
check("inventory cancellation preserves XP", 12, $player->getXpManager()->getXpLevel());
check("inventory cancellation preserves destination", true, $player->getInventory()->getItem(3)->isNull());

withListener(PlayerExperienceChangeEvent::class, fn(PlayerExperienceChangeEvent $event) => $event->cancel(), function() use ($transaction) : void{
	requireException("XP event cancellation", TransactionCancelledException::class, fn() => $transaction->execute());
});
check("XP cancellation preserves material", 10, $anvil->getItem(AnvilInventory::SLOT_MATERIAL)->getCount());
check("XP cancellation preserves XP", 12, $player->getXpManager()->getXpLevel());

withListener(PlayerExperienceChangeEvent::class, fn(PlayerExperienceChangeEvent $event) => $event->setNewLevel(12), function() use ($transaction) : void{
	requireException("XP event cannot waive the debit", TransactionCancelledException::class, fn() => $transaction->execute());
});
check("altered XP event preserves destination", true, $player->getInventory()->getItem(3)->isNull());

withListener(InventoryTransactionEvent::class, function() use ($anvil) : void{
	$anvil->setItem(AnvilInventory::SLOT_MATERIAL, VanillaItems::DIAMOND()->setCount(1));
}, function() use ($transaction) : void{
	requireException("changed material after event", TransactionValidationException::class, fn() => $transaction->execute());
});
check("stale transaction preserves XP", 12, $player->getXpManager()->getXpLevel());
check("stale transaction preserves destination", true, $player->getInventory()->getItem(3)->isNull());

[$player, $anvil] = fixture();
$transaction = new AnvilTransaction($player, $anvil, [[$player->getInventory(), 3, 1]]);
withListener(PlayerExperienceChangeEvent::class, function() use ($player) : void{
	$player->getInventory()->setItem(3, VanillaItems::STICK());
}, function() use ($transaction) : void{
	requireException("destination became occupied in XP event", TransactionValidationException::class, fn() => $transaction->execute());
});
check("stale destination preserves existing item", VanillaItems::STICK()->getTypeId(), $player->getInventory()->getItem(3)->getTypeId());
check("stale destination preserves XP", 12, $player->getXpManager()->getXpLevel());

[$player, $anvil] = fixture(2);
requireException("insufficient levels", TransactionValidationException::class, fn() => (new AnvilTransaction($player, $anvil, [[$player->getInventory(), 0, 1]]))->execute());
check("insufficient levels preserve the source", 1000, $anvil->getItem(AnvilInventory::SLOT_INPUT)->getDamage());
requireException("another player inventory is rejected", TransactionValidationException::class, fn() => (new AnvilTransaction($player, $anvil, [[$other->getInventory(), 0, 1]]))->execute());
requireException("arbitrary inventory is rejected", TransactionValidationException::class, fn() => (new AnvilTransaction($player, $anvil, [[new SimpleInventory(1), 0, 1]]))->execute());
requireException("invalid cursor slot is rejected", TransactionValidationException::class, fn() => (new AnvilTransaction($player, $anvil, [[$player->getCursorInventory(), 1, 1]]))->execute());

$player->getInventory()->setItem(0, VanillaItems::STICK());
requireException("occupied destination is rejected", TransactionValidationException::class, fn() => (new AnvilTransaction($player, $anvil, [[$player->getInventory(), 0, 1]]))->execute());
requireException("invalid output count is rejected", TransactionValidationException::class, fn() => (new AnvilTransaction($player, $anvil, [[$player->getInventory(), 1, 2]]))->execute());
$forged = new AnvilTransaction($player, $anvil, [[$player->getInventory(), 1, 1]]);
requireException("external actions are rejected", LogicException::class, fn() => $forged->addAction(new SlotChangeAction($player->getInventory(), 1, VanillaItems::AIR(), VanillaItems::DIAMOND()->setCount(64))));

$player->setTestWindow(null);
requireException("closed window is rejected", TransactionValidationException::class, fn() => (new AnvilTransaction($player, $anvil, [[$player->getInventory(), 1, 1]]))->execute());
$player->setTestWindow($anvil);
$player->spectator = true;
requireException("spectator is rejected", TransactionValidationException::class, fn() => (new AnvilTransaction($player, $anvil, [[$player->getInventory(), 1, 1]]))->execute());
$player->spectator = false;
$player->creative = true;
(new AnvilTransaction($player, $anvil, [[$player->getInventory(), 1, 1]]))->execute();
check("creative does not spend XP", 2, $player->getXpManager()->getXpLevel());
check("creative receives repaired output", 0, $player->getInventory()->getItem(1)->getDamage());

[$player, $anvil] = fixture();
$player->getInventory()->getListeners()->add(CallbackInventoryListener::onAnyChange(static function(Inventory $inventory) : void{
	throw new RuntimeException("Simulated slot listener failure");
}));
requireException("failed commit preserves authoritative state", TransactionValidationException::class, fn() => (new AnvilTransaction($player, $anvil, [[$player->getInventory(), 0, 1]]))->execute());
check("failed commit restores input", 1000, $anvil->getItem(AnvilInventory::SLOT_INPUT)->getDamage());
check("failed commit restores material", 10, $anvil->getItem(AnvilInventory::SLOT_MATERIAL)->getCount());
check("failed commit restores destination", true, $player->getInventory()->getItem(0)->isNull());
check("failed commit leaves XP intact", 12, $player->getXpManager()->getXpLevel());

[$player, $anvil] = fixture();
$player->getInventory()->getListeners()->add(CallbackInventoryListener::onAnyChange(static function(Inventory $inventory) use ($player) : void{
	if (!$inventory->isSlotEmpty(0)) {
		$player->getXpManager()->setXpAndProgressNoEvent(10, 0.5);
	}
}));
requireException("XP changed during slot updates", TransactionValidationException::class, fn() => (new AnvilTransaction($player, $anvil, [[$player->getInventory(), 0, 1]]))->execute());
check("XP changed during slot updates preserves external XP change", 10, $player->getXpManager()->getXpLevel());
check("XP changed during slot updates restores input", 1000, $anvil->getItem(AnvilInventory::SLOT_INPUT)->getDamage());
check("XP changed during slot updates restores destination", true, $player->getInventory()->getItem(0)->isNull());

[$player, $anvil] = fixture();
$anvil->setItem(AnvilInventory::SLOT_INPUT, VanillaItems::STICK()->setCount(10));
$anvil->setItem(AnvilInventory::SLOT_MATERIAL, VanillaItems::AIR());
$inventory = $player->getInventory();
$inventory->setItem(1, VanillaItems::STICK()->setCount(61)->setCustomName("Bundle"));
$transfers = [[$inventory, 1, 3], [$inventory, 2, 7]];
$transaction = new AnvilTransaction($player, $anvil, $transfers, "Bundle");
$inventory->getListeners()->add($listener = new CallbackInventoryListener(static function(Inventory $inventory, int $slot) : void{
	if($slot === 2){
		throw new RuntimeException("Simulated failure on second output slot");
	}
}, null));
requireException("failed split", TransactionValidationException::class, fn() => $transaction->execute());
check("failed split restores original input", 10, $anvil->getItem(AnvilInventory::SLOT_INPUT)->getCount());
check("failed split restores original destination stack", 61, $inventory->getItem(1)->getCount());
check("failed split restores second destination", true, $inventory->getItem(2)->isNull());
check("failed split does not debit XP", 12, $player->getXpManager()->getXpLevel());

$inventory->getListeners()->remove($listener);
$transaction->execute();
check("split fills first stack", 64, $inventory->getItem(1)->getCount());
check("split creates remaining stack", 7, $inventory->getItem(2)->getCount());
check("split costs only one rename", 11, $player->getXpManager()->getXpLevel());

if ($failures === 0) {
	echo "OK   anvil transactions, rollback and split output\n";
}
exit($failures === 0 ? 0 : 1);
