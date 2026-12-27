<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Blocks\Redstone\HopperTransfer;
use Nexly\Blocks\Redstone\NexlyHopper;
use Nexly\Blocks\Vanilla\NativeBlockAdapter;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Hopper;
use pocketmine\block\inventory\BrewingStandInventory;
use pocketmine\block\inventory\FurnaceInventory;
use pocketmine\block\inventory\HopperInventory;
use pocketmine\block\VanillaBlocks;
use pocketmine\crafting\FurnaceType;
use pocketmine\entity\animation\Animation;
use pocketmine\entity\object\ItemEntity;
use pocketmine\inventory\CallbackInventoryListener;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\SimpleInventory;
use pocketmine\inventory\transaction\action\validator\SlotValidator;
use pocketmine\inventory\transaction\TransactionValidationException;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\world\Position;

function checkHopper(bool $condition, string $message) : void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

$source = new SimpleInventory(3);
$destination = new SimpleInventory(2);
$namedIron = VanillaItems::IRON_INGOT()->setCustomName('Named hopper cargo');
$source->setItem(1, (clone $namedIron)->setCount(3));
$source->setItem(2, VanillaItems::GOLD_INGOT()->setCount(2));
$destination->setItem(0, VanillaItems::IRON_INGOT()->setCount(9));
$destination->setItem(1, (clone $namedIron)->setCount(63));

checkHopper(HopperTransfer::move($source, $destination, Facing::EAST), 'First available source slot should transfer');
checkHopper($source->getItem(1)->equalsExact((clone $namedIron)->setCount(2)), 'Exactly one named item must leave the source');
checkHopper($source->getItem(2)->equalsExact(VanillaItems::GOLD_INGOT()->setCount(2)), 'The later source slot must be untouched');
checkHopper($destination->getItem(0)->equalsExact(VanillaItems::IRON_INGOT()->setCount(9)), 'Named cargo must remain separate from plain items');
checkHopper($destination->getItem(1)->equalsExact((clone $namedIron)->setCount(64)), 'The compatible stack must retain its name at capacity');
checkHopper(!HopperTransfer::move($source, $destination, Facing::EAST), 'An inventory without room must reject the transfer');
checkHopper($source->getItem(1)->equalsExact((clone $namedIron)->setCount(2)), 'A blocked transfer must preserve the source stack');
checkHopper(!HopperTransfer::move($source, $source, Facing::DOWN), 'A transfer to the same inventory must do nothing');
checkHopper(!HopperTransfer::move(new SimpleInventory(1), $destination, Facing::DOWN), 'An empty source must do nothing');

$source = new SimpleInventory(2);
$source->setItem(0, VanillaItems::ENDER_PEARL()->setCount(2));
$source->setItem(1, VanillaItems::GOLD_INGOT()->setCount(2));
$destination->setItem(0, VanillaItems::ENDER_PEARL()->setCount(15));
$destination->setItem(1, VanillaItems::GOLD_INGOT());
checkHopper(HopperTransfer::move($source, $destination, Facing::DOWN), 'A compatible stack under its item limit should accept one item');
checkHopper($destination->getItem(0)->equalsExact(VanillaItems::ENDER_PEARL()->setCount(16)), 'Transfer must respect the item stack limit');
checkHopper(HopperTransfer::move($source, $destination, Facing::DOWN), 'A later source slot should transfer when an earlier slot is blocked');
checkHopper($source->getItem(0)->equalsExact(VanillaItems::ENDER_PEARL()), 'The full pearl stack must leave the source pearl in place');
checkHopper($source->getItem(1)->equalsExact(VanillaItems::GOLD_INGOT()), 'Only one item from the later slot should leave');
checkHopper($destination->getItem(1)->equalsExact(VanillaItems::GOLD_INGOT()->setCount(2)), 'The later slot must increment its compatible stack');

$holder = new Position(0, 0, 0, null);
$furnace = new FurnaceInventory($holder, FurnaceType::FURNACE);
$source = new SimpleInventory(2);
$destination = new SimpleInventory(3);
$source->setItem(0, VanillaItems::RAW_IRON()->setCount(2));
$source->setItem(1, VanillaItems::COAL()->setCount(2));
checkHopper(HopperTransfer::move($source, $furnace, Facing::DOWN), 'Items entering the furnace from above should reach its input slot');
checkHopper($furnace->getSmelting()->equalsExact(VanillaItems::RAW_IRON()), 'Exactly one raw iron should enter the furnace input');
checkHopper(HopperTransfer::move($source, $furnace, Facing::EAST), 'Fuel entering the furnace laterally should reach its fuel slot');
checkHopper($furnace->getFuel()->equalsExact(VanillaItems::COAL()), 'Lateral insertion must select the coal');
checkHopper($source->getItem(0)->equalsExact(VanillaItems::RAW_IRON()), 'Lateral insertion must leave non-fuel in the source');
checkHopper($furnace->getResult()->isNull(), 'The output slot must remain empty during insertion');

$furnace->setResult(VanillaItems::IRON_INGOT());
checkHopper(HopperTransfer::move($furnace, $destination, Facing::DOWN), 'Extraction from below must reach the furnace output');
checkHopper($destination->getItem(0)->equalsExact(VanillaItems::IRON_INGOT()), 'The destination must receive the smelted iron');
checkHopper(!HopperTransfer::move($furnace, $destination, Facing::DOWN), 'Raw input and unburned fuel must be unavailable from below');
checkHopper($furnace->getSmelting()->equalsExact(VanillaItems::RAW_IRON()), 'Extraction must preserve unprocessed input');
checkHopper($furnace->getFuel()->equalsExact(VanillaItems::COAL()), 'Extraction must preserve unburned fuel');
$furnace->setFuel(VanillaItems::BUCKET());
checkHopper(HopperTransfer::move($furnace, $destination, Facing::DOWN), 'An empty bucket in the fuel slot must be extractable from below');
checkHopper($destination->getItem(1)->equalsExact(VanillaItems::BUCKET()), 'The destination must receive the empty bucket');
checkHopper($furnace->getFuel()->isNull(), 'Extraction must clear the empty bucket from the fuel slot');

$brewing = new BrewingStandInventory($holder);
$source = new SimpleInventory(3);
$source->setItem(0, VanillaItems::IRON_INGOT());
$source->setItem(1, VanillaItems::POTION());
$source->setItem(2, VanillaItems::BLAZE_POWDER()->setCount(2));
checkHopper(HopperTransfer::move($source, $brewing, Facing::WEST), 'Lateral insertion should supply a potion to a bottle slot');
checkHopper($brewing->getItem(BrewingStandInventory::SLOT_BOTTLE_LEFT)->equalsExact(VanillaItems::POTION()), 'The potion must occupy the first available bottle slot');
checkHopper(HopperTransfer::move($source, $brewing, Facing::WEST), 'Lateral insertion should supply blaze powder to the fuel slot');
checkHopper($brewing->getItem(BrewingStandInventory::SLOT_FUEL)->equalsExact(VanillaItems::BLAZE_POWDER()), 'Exactly one blaze powder should enter the fuel slot');
checkHopper($source->getItem(0)->equalsExact(VanillaItems::IRON_INGOT()), 'The brewing stand must reject unrelated items inserted laterally');
checkHopper($brewing->getItem(BrewingStandInventory::SLOT_INGREDIENT)->isNull(), 'Lateral insertion must leave the ingredient slot empty');
checkHopper($source->getItem(2)->equalsExact(VanillaItems::BLAZE_POWDER()), 'Brewing fuel transfer must preserve the rest of the source stack');

// An inventory observer must never see the same unit in both containers.
$left = new SimpleInventory(1);
$right = new SimpleInventory(1);
$left->setItem(0, $namedIron);
$reads = 0;
$observe = CallbackInventoryListener::onAnyChange(static function () use ($left, $right, &$reads) : void {
	checkHopper($left->getItem(0)->isNull() && $right->getItem(0)->getCount() === 1, 'An observer saw an incomplete transfer');
	++$reads;
});
$left->getListeners()->add($observe);
$right->getListeners()->add($observe);
$validator = new class implements SlotValidator {
	public function validate(Inventory $inventory, Item $item, int $slot) : ?TransactionValidationException
	{
		return new TransactionValidationException('Protected slot');
	}
};
$right->getSlotValidators()->add($validator);
checkHopper(!HopperTransfer::move($left, $right, Facing::EAST) && $reads === 0 && $left->getItem(0)->equalsExact($namedIron), 'Rejected slot changed');
$right->getSlotValidators()->remove($validator);
checkHopper(HopperTransfer::move($left, $right, Facing::EAST) && $reads === 2, 'Expected one notification per inventory');

// Exercise PocketMine's real setStackSize() with an injected broadcast failure.
$drop = new class extends ItemEntity {
	public function __construct() { $this->item = VanillaItems::GOLD_INGOT()->setCount(5); }
	public function __destruct() {}
	public function broadcastAnimation(Animation $animation, ?array $targets = null) : void
	{
		throw new RuntimeException('Animation interrupted');
	}
};
$oneSlot = new HopperInventory($holder, 1);
$oneSlot->setMaxStackSize(3);
$notifications = 0;
$oneSlot->getListeners()->add(CallbackInventoryListener::onAnyChange(static function () use (&$notifications) : void {
	++$notifications;
}));
try {
	HopperTransfer::collect($oneSlot, $drop);
	throw new RuntimeException('Publication error was swallowed');
} catch (RuntimeException $e) {
	checkHopper($e->getMessage() === 'Animation interrupted', 'Wrong publication failure');
}
checkHopper($oneSlot->getItem(0)->getCount() === 3 && $drop->getItem()->getCount() === 2 && $notifications === 1, 'Items lost after a failed broadcast');
checkHopper(!HopperTransfer::collect($oneSlot, $drop) && $notifications === 1, 'No room for remaining items');
echo "OK   hopper validators, listeners, inventory limit and partial pickup interrupted during broadcast\n";

$prototype = VanillaBlocks::HOPPER()->setFacing(Facing::WEST)->setPowered(true);
$adapted = NativeBlockAdapter::adapt($prototype);
checkHopper($adapted instanceof NexlyHopper, 'The native hopper prototype must receive the Nexly adapter');
checkHopper($adapted->getTypeId() === $prototype->getTypeId(), 'The adapter must preserve the hopper type ID');
checkHopper($adapted->getFacing() === Facing::WEST && $adapted->isPowered(), 'The adapter must preserve facing and power');

$custom = new class($prototype->getIdInfo(), 'Specialized hopper', new BlockTypeInfo($prototype->getBreakInfo())) extends Hopper {};
checkHopper(NativeBlockAdapter::adapt($custom) === $custom, 'A specialized hopper must retain its own behavior');

echo "OK   hopper transfers preserve slots, item data, counts, and capacity\n";
echo "OK   sided furnace and brewing stand transfers, native hopper adaptation\n";
