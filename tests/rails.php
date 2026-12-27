<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/fixtures/TickServer.php';

use Nexly\Blocks\Redstone\MinecartActivatorTarget;
use Nexly\Blocks\Redstone\NexlyActivatorRail;
use Nexly\Blocks\Redstone\NexlyDetectorRail;
use Nexly\Blocks\Redstone\NexlyPoweredRail;
use Nexly\Blocks\Redstone\Power;
use Nexly\Listeners\DetectorRailListener;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\tile\Tile;
use pocketmine\data\bedrock\block\BlockLegacyMetadata as Shape;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\Location;
use pocketmine\event\block\BlockUpdateEvent;
use pocketmine\event\world\ChunkLoadEvent;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\InventoryHolder;
use pocketmine\inventory\SimpleInventory;
use pocketmine\item\VanillaItems;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\entity\EntityIds;
use pocketmine\world\format\Chunk;
use pocketmine\world\World;

final class RailTestWorld extends World
{
	private array $blocks = [];
	public array $updates = [];
	public array $delays = [];
	public array $wakeups = [];

	public array $entities = [];
	private TickServer $clock;

	public function __construct()
	{
		$this->clock = new TickServer();
	}

	public function getServer() : TickServer { return $this->clock; }

	public function isLoaded() : bool { return true; }

	public function getBlockAt(int $x, int $y, int $z, bool $cached = true, bool $addToCache = true) : Block
	{
		$block = $this->blocks["$x:$y:$z"] ?? VanillaBlocks::AIR();
		$block->position($this, $x, $y, $z);
		return $block;
	}

	public function setBlockAt(int $x, int $y, int $z, Block $block, bool $update = true) : void
	{
		$this->blocks["$x:$y:$z"] = clone $block;
	}

	public function getNearbyEntities(AxisAlignedBB $bb, ?\pocketmine\entity\Entity $entity = null) : array
	{
		return array_values(array_filter($this->entities, static fn (Entity $candidate) =>
			$candidate !== $entity && $bb->intersectsWith($candidate->getBoundingBox())));
	}

	public function getTile(Vector3 $pos) : ?Tile { return null; }

	public function notifyNeighbourBlockUpdate(Vector3 $pos) : void
	{
		$this->updates[] = [$pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ()];
	}

	public function scheduleDelayedBlockUpdate(Vector3 $pos, int $delay) : void
	{
		$this->delays[] = $delay;
		$this->wakeups[$pos->getFloorX() . ':' . $pos->getFloorY() . ':' . $pos->getFloorZ()] = $delay;
	}
}

class RailTestCart extends Entity
{
	public bool $alive = true;
	public int $motionWrites = 0;

	public function __construct(World $world, Vector3 $position, Vector3 $motion)
	{
		$this->id = self::nextRuntimeId();
		$this->location = new Location($position->x, $position->y, $position->z, $world, 0, 0);
		$this->motion = $motion;
		$this->boundingBox = (new AxisAlignedBB(-0.45, 0, -0.45, 0.45, 0.7, 0.45))
			->offset($position->x, $position->y, $position->z);
	}

	public function __destruct() {}
	public function isAlive() : bool { return $this->alive; }
	public static function getNetworkTypeId() : string { return EntityIds::MINECART; }
	protected function getInitialSizeInfo() : EntitySizeInfo { return new EntitySizeInfo(0.7, 0.9); }
	protected function getInitialDragMultiplier() : float { return 0.0; }
	protected function getInitialGravity() : float { return 0.0; }

	public function setMotion(Vector3 $motion) : bool
	{
		++$this->motionWrites;
		return parent::setMotion($motion);
	}
}

final class RailTestOtherEntity extends RailTestCart
{
	public static function getNetworkTypeId() : string { return EntityIds::PIG; }
}

final class RailTestActivatorCart extends RailTestCart implements MinecartActivatorTarget
{
	public array $activations = [];

	public function onNexlyActivatorRail(NexlyActivatorRail $rail, bool $powered) : void
	{
		$this->activations[] = $powered;
	}
}

function checkMotion(Entity $entity, float $x, float $y, float $z, string $message) : void
{
	$motion = $entity->getMotion();
	checkRail(abs($motion->x - $x) < 1e-8 && abs($motion->y - $y) < 1e-8 && abs($motion->z - $z) < 1e-8, $message);
}

function checkRail(bool $ok, string $message) : void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

$vanilla = VanillaBlocks::POWERED_RAIL();
$rail = (new NexlyPoweredRail($vanilla->getIdInfo(), $vanilla->getName(), new BlockTypeInfo($vanilla->getBreakInfo())))
	->setShape(Shape::RAIL_STRAIGHT_EAST_WEST);
$slope = (clone $rail)->setShape(Shape::RAIL_ASCENDING_EAST);
$vanilla = VanillaBlocks::ACTIVATOR_RAIL();
$activator = (new NexlyActivatorRail($vanilla->getIdInfo(), $vanilla->getName(), new BlockTypeInfo($vanilla->getBreakInfo())))
	->setShape(Shape::RAIL_STRAIGHT_EAST_WEST);

$world = new RailTestWorld();
for ($x = 0; $x <= 17; ++$x) {
	$y = $x > 0 ? 2 : 1;
	$world->setBlockAt($x, $y - 1, 0, VanillaBlocks::STONE());
	$world->setBlockAt($x, $y, 0, $x === 0 ? $slope : $rail);
}
$world->setBlockAt(0, 1, 1, VanillaBlocks::REDSTONE());
$world->getBlockAt(0, 1, 0)->onNearbyBlockChange();
for ($x = 0; $x <= 17; ++$x) {
	checkRail($world->getBlockAt($x, $x > 0 ? 2 : 1, 0)->isPowered() === ($x <= 8), "Wrong power at distance $x");
}
checkRail($world->getBlockAt(0, 1, 0)->getShape() === Shape::RAIL_ASCENDING_EAST, 'Power change reset the slope');
checkRail(($world->wakeups['8:2:0'] ?? null) === 1 && !isset($world->wakeups['9:2:0']), 'A remote power change must wake the last affected rail');

$world->setBlockAt(8, 2, 1, VanillaBlocks::REDSTONE());
$world->getBlockAt(8, 2, 0)->onNearbyBlockChange();
checkRail($world->getBlockAt(16, 2, 0)->isPowered(), 'A new source on an already powered rail did not extend the range');
checkRail(!$world->getBlockAt(17, 2, 0)->isPowered(), 'Signal exceeded the range of the new source');

$world->setBlockAt(8, 2, 1, VanillaBlocks::AIR());
$world->getBlockAt(8, 2, 0)->onNearbyBlockChange();
checkRail($world->getBlockAt(8, 2, 0)->isPowered(), 'The first source should still power distance eight');
checkRail(!$world->getBlockAt(9, 2, 0)->isPowered(), 'Removing the new source left power past the original range');

$world->getBlockAt(0, 1, 0)->onBreak(VanillaItems::AIR());
checkRail(in_array([1, 2, 0], $world->updates, true), 'Breaking a slope did not notify the diagonal rail');
$world->getBlockAt(1, 2, 0)->onNearbyBlockChange();
checkRail(!$world->getBlockAt(1, 2, 0)->isPowered(), 'A disconnected rail still has power');

$world = new RailTestWorld();
for ($x = 0; $x <= 3; ++$x) {
	$world->setBlockAt($x, 0, 0, VanillaBlocks::STONE());
	$world->setBlockAt($x, 1, 0, $x < 2 ? $activator : $rail);
}
$world->setBlockAt(0, 1, 1, VanillaBlocks::REDSTONE());
$world->getBlockAt(0, 1, 0)->onNearbyBlockChange();
checkRail($world->getBlockAt(1, 1, 0)->isPowered(), 'Activator rails did not propagate power');
checkRail(!$world->getBlockAt(2, 1, 0)->isPowered(), 'Power crossed rail types');

$vanilla = VanillaBlocks::DETECTOR_RAIL();
$detector = (new NexlyDetectorRail($vanilla->getIdInfo(), $vanilla->getName(), new BlockTypeInfo($vanilla->getBreakInfo())))
	->setActivated(true);
$world->setBlockAt(0, 1, 1, $detector);
$world->getBlockAt(0, 1, 0)->onNearbyBlockChange();
checkRail($world->getBlockAt(1, 1, 0)->isPowered(), 'The active detector did not power the activator rails');
$world->getBlockAt(0, 1, 1)->onScheduledUpdate();
checkRail(!$world->getBlockAt(0, 1, 1)->isActivated(), 'Empty detector kept emitting');
$world->getBlockAt(0, 1, 0)->onNearbyBlockChange();
checkRail(!$world->getBlockAt(1, 1, 0)->isPowered(), 'Signal from an empty detector remained on the activator rails');

echo "OK   rail range, removal, slope, separation and empty detection\n";

$world = new RailTestWorld();
$world->setBlockAt(0, 1, 0, (clone $rail)->setPowered(true));
$poweredRail = $world->getBlockAt(0, 1, 0);
checkRail($poweredRail->hasEntityCollision(), 'Powered rail did not register its entity collision hook');

$cart = new RailTestCart($world, new Vector3(0.5, 1.0625, 0.5), new Vector3(0.1, 0, 0.03));
$nearbyCart = new RailTestCart($world, new Vector3(1.05, 1.0625, 0.5), new Vector3(0.1, 0, 0));
$aboveCart = new RailTestCart($world, new Vector3(0.5, 1.65, 0.5), new Vector3(0.1, 0, 0));
$otherEntity = new RailTestOtherEntity($world, new Vector3(0.5, 1.0625, 0.5), new Vector3(0.1, 0, 0));
$deadCart = new RailTestCart($world, new Vector3(0.5, 1.0625, 0.5), new Vector3(0.1, 0, 0));
$deadCart->alive = false;
$despawningCart = new RailTestCart($world, new Vector3(0.5, 1.0625, 0.5), new Vector3(0.1, 0, 0));
$despawningCart->flagForDespawn();
$world->entities = [$cart, $nearbyCart, $aboveCart, $otherEntity, $deadCart, $despawningCart];
$poweredRail->onEntityInside($cart);
$poweredRail->onScheduledUpdate();
checkMotion($cart, 0.16, 0, 0, 'Powered rail did not apply exactly one boost along its track');
checkRail($cart->motionWrites === 1 && in_array(1, $world->delays, true), 'Powered rail did not schedule occupied updates');
foreach ([$nearbyCart, $aboveCart, $otherEntity, $deadCart, $despawningCart] as $entity) {
	$poweredRail->onEntityInside($entity);
	checkRail($entity->motionWrites === 0, 'Rail affected a neighbouring, airborne, dead, despawning or unrelated entity');
}
++$world->getServer()->tick;
$poweredRail->onScheduledUpdate();
checkMotion($cart, 0.22, 0, 0, 'Powered rail did not accelerate on the next tick');
$cart->setMotion(new Vector3(0.39, 0, 0));
++$world->getServer()->tick;
$poweredRail->onScheduledUpdate();
checkMotion($cart, 0.4, 0, 0, 'Powered rail exceeded the speed cap');

++$world->getServer()->tick;
$world->setBlockAt(0, 1, 0, (clone $rail)->setPowered(false));
checkRail(!$poweredRail->onEntityInside($cart), 'A changed rail did not invalidate the cached block');
checkMotion($cart, 0.2, 0, 0, 'The unpowered rail did not brake the moving cart');
$cart->setMotion(new Vector3(0.02, 0, 0));
$world->delays = [];
++$world->getServer()->tick;
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkMotion($cart, 0, 0, 0, 'The unpowered rail did not stop a slow cart');
checkRail($world->delays === [], 'A stopped cart should not leave a permanent scheduled scan');

$world->setBlockAt(0, 1, 0, (clone $rail)->setPowered(true));
$world->setBlockAt(-1, 1, 0, VanillaBlocks::STONE());
$world->setBlockAt(0, 0, 0, VanillaBlocks::STONE());
$world->setBlockAt(0, 1, 1, VanillaBlocks::REDSTONE());
$world->getBlockAt(0, 1, 0)->onNearbyBlockChange();
checkRail($world->delays === [1], 'A new wall next to a powered rail must wake a stationary cart');
++$world->getServer()->tick;
unset($world->updateEntities[$cart->getId()]);
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkMotion($cart, 0.02, 0, 0, 'A stopped cart was not launched away from the wall');
checkRail(($world->updateEntities[$cart->getId()] ?? null) === $cart, 'A parked cart was given velocity but was never woken');
$world->setBlockAt(-1, 1, 0, VanillaBlocks::GLASS());
$cart->setMotion(Vector3::zero());
++$world->getServer()->tick;
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkMotion($cart, 0, 0, 0, 'A transparent block launched the stationary cart');

$world->setBlockAt(0, 1, 0, (clone $rail)->setShape(Shape::RAIL_STRAIGHT_NORTH_SOUTH)->setPowered(true));
$cart->setMotion(new Vector3(0, 0, -0.1));
++$world->getServer()->tick;
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkMotion($cart, 0, 0, -0.16, 'North-south powered rail lost the direction of travel');

$world->setBlockAt(0, 1, 0, (clone $slope)->setPowered(true));
$slopedCart = new RailTestCart($world, new Vector3(0.5, 1.5625, 0.5), new Vector3(0.1, 0, 0));
$world->entities = [$slopedCart];
$world->getBlockAt(0, 1, 0)->onEntityInside($slopedCart);
checkMotion($slopedCart, 0.16, 0.16, 0, 'Ascending powered rail did not apply uphill motion');
$slopedCart->setMotion(Vector3::zero());
++$world->getServer()->tick;
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkMotion($slopedCart, -0.02, -0.02, 0, 'A stationary cart did not start downhill');
$world->setBlockAt(0, 1, 0, (clone $slope)->setPowered(false));
++$world->getServer()->tick;
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkMotion($slopedCart, 0, 0, 0, 'Unpowered slope did not stop a slow downhill cart');

$world->setBlockAt(0, 1, 0, (clone $activator)->setPowered(true));
$contact = $world->getBlockAt(0, 1, 0);
$effectCart = new RailTestActivatorCart($world, new Vector3(0.5, 1.0625, 0.5), Vector3::zero());
$world->entities = [$effectCart, $cart];
$contact->onEntityInside($effectCart);
$contact->onEntityInside($cart);
$contact->onScheduledUpdate();
checkRail($effectCart->activations === [true] && $effectCart->motionWrites === 0, 'Activator fired more than once or altered motion');
++$world->getServer()->tick;
$world->setBlockAt(0, 1, 0, (clone $activator)->setPowered(false));
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkRail($effectCart->activations === [true, false], 'Activator rail did not deliver the unpowered state');

$world->setBlockAt(0, 1, 0, (clone $detector)->setActivated(false));
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkRail($world->getBlockAt(0, 1, 0)->isActivated(), 'Detector did not recognise a live plugin minecart');
$world->entities = [$deadCart, $despawningCart, $otherEntity];
$world->getServer()->tick += 19;
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkRail($world->getBlockAt(0, 1, 0)->isActivated(), 'Detector lost its 20 tick pulse early');
++$world->getServer()->tick;
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkRail(!$world->getBlockAt(0, 1, 0)->isActivated(), 'Detector recognised an invalid entity');

echo "OK   powered rail acceleration, braking, launch, slopes and activator callbacks\n";

class RailTestChestCart extends RailTestCart implements InventoryHolder
{
	protected const SIZE = 27;
	public static function getNetworkTypeId() : string { return EntityIds::CHEST_MINECART; }
	private SimpleInventory $inventory;

	public function __construct(World $world, Vector3 $position, Vector3 $motion)
	{
		parent::__construct($world, $position, $motion);
		$this->inventory = new SimpleInventory(static::SIZE);
	}

	public function getInventory() : Inventory { return $this->inventory; }
}

final class RailTestHopperCart extends RailTestChestCart
{
	protected const SIZE = 5;
	public static function getNetworkTypeId() : string { return EntityIds::HOPPER_MINECART; }
}

final class RailTestOtherHolder extends RailTestChestCart
{
	public static function getNetworkTypeId() : string { return EntityIds::PIG; }
}

$world = new RailTestWorld();
$active = (clone $detector)->setActivated(true);
$world->setBlockAt(0, 1, 0, $active);
$comparator = VanillaBlocks::REDSTONE_COMPARATOR()->setFacing(Facing::WEST);

$checkComparator = static function (array $entities, int $expected, string $message) use ($world, $comparator) : void {
	$world->entities = $entities;
	// direct, then behind an opaque block
	foreach ([[1, false], [2, false], [2, true]] as [$x, $powered]) {
		if ($x === 2) {
			$world->setBlockAt(1, 1, 0, VanillaBlocks::STONE());
		}
		if ($powered) {
			$world->setBlockAt(1, 2, 0, VanillaBlocks::STONE_BUTTON()->setFacing(Facing::UP)->setPressed(true));
		}
		$world->setBlockAt($x, 1, 0, $comparator);
		if ($powered) {
			checkRail(Power::from($world->getBlockAt($x, 1, 0), Facing::WEST) === 15, 'Control conductor did not receive 15');
		}
		$actual = Power::comparatorInput($world->getBlockAt($x, 1, 0));
		$world->setBlockAt(1, 2, 0, VanillaBlocks::AIR());
		checkRail($actual === $expected, "$message (distance $x): expected $expected, got $actual");
		$world->setBlockAt($x, 1, 0, VanillaBlocks::AIR());
	}
};
$position = new Vector3(0.5, 1.0625, 0.5);
$dirt = static fn (int $count) => VanillaBlocks::DIRT()->asItem()->setCount($count);

$plainCart = new RailTestCart($world, $position, Vector3::zero());
$chestCart = new RailTestChestCart($world, $position, Vector3::zero());
$hopperCart = new RailTestHopperCart($world, $position, Vector3::zero());
$checkComparator([$plainCart], 0, 'A minecart without inventory must read zero');
checkRail(Power::output($world->getBlockAt(0, 1, 0), Facing::EAST) === 15, 'Active detector rail lost its classic power');
$checkComparator([$chestCart], 0, 'An empty chest minecart must read zero');
$checkComparator([$hopperCart], 0, 'An empty hopper minecart must read zero');

$chestCart->getInventory()->setContents([$dirt(64)]);
$checkComparator([$chestCart], 1, 'One stack in a chest minecart');
$chestCart->getInventory()->setContents(array_merge(
	array_map(static fn () => VanillaItems::DIAMOND_SWORD(), range(1, 13)),
	[$dirt(32)]
));
$checkComparator([$chestCart], 8, 'Partial chest minecart with unstackable items');
$hopperCart->getInventory()->setContents([VanillaItems::DIAMOND_SWORD(), $dirt(32), VanillaItems::SNOWBALL()->setCount(8)]);
$checkComparator([$hopperCart], 6, 'Partial hopper minecart with mixed stack sizes');
$hopperCart->getInventory()->setContents(array_map(static fn () => $dirt(64), range(1, 5)));
$checkComparator([$hopperCart], 15, 'Full hopper minecart');
$hopperCart->getInventory()->clearAll();
$checkComparator([$hopperCart], 0, 'A content change was not reflected');

$checkComparator([], 0, 'A removed minecart kept its signal');
$chestCart->alive = false;
$checkComparator([$chestCart], 0, 'A dead minecart kept its signal');
$chestCart->alive = true;

$world->setBlockAt(0, 1, 0, (clone $detector)->setActivated(false));
$checkComparator([$chestCart], 0, 'An inactive detector read a minecart');
$world->setBlockAt(0, 1, 0, $active);

$otherHolder = new RailTestOtherHolder($world, $position, Vector3::zero());
$otherHolder->getInventory()->setContents([$dirt(64)]);
$checkComparator([$otherHolder], 0, 'An unrecognised entity with an inventory was read');
$checkComparator([$otherHolder, $chestCart], 8, 'An unrecognised entity hid the minecart');

$checkComparator([$chestCart, $plainCart], 0, 'The lowest minecart ID must win, even without inventory');
$laterCart = new RailTestChestCart($world, $position, Vector3::zero());
$laterCart->getInventory()->setContents([$dirt(64)]);
$checkComparator([$laterCart, $chestCart], 8, 'The lowest minecart ID must win regardless of order');
$chestCart->getInventory()->clearAll();
$checkComparator([$laterCart, $chestCart], 0, 'The lowest minecart ID must win, even when empty');

echo "OK   detector rail comparator output from minecart inventories\n";

// A rail with no tile must wake after a world restart. Check the actual cells
// in both positive and negative sections, including an unused palette entry.
$world = new RailTestWorld();
$chunk = new Chunk([], true);
$listener = new DetectorRailListener($detector);
$expected = [];
$i = 0;
foreach ($detector->generateStatePermutations() as $railState) {
	if (!$railState->isActivated()) {
		continue;
	}
	$x = $i + 1;
	$y = ($i % 2 === 0 ? -31 : 112) + $i;
	$z = 14 - $i;
	$chunk->setBlockStateId($x, $y, $z, $railState->getStateId());
	$expected[($x - 32) . ':' . $y . ':' . ($z + 48)] = 1;
	++$i;
}
$chunk->setBlockStateId(8, -31, 0, (clone $detector)->setActivated(false)->getStateId());
$chunk->setBlockStateId(12, 16, 5, $active->getStateId());
$chunk->setBlockStateId(12, 16, 5, VanillaBlocks::STONE()->getStateId());
$listener->onChunkLoad(new ChunkLoadEvent($world, -2, 3, $chunk, false));
ksort($expected);
ksort($world->wakeups);
checkRail($i === 6 && $world->wakeups === $expected, 'Detector load scanned the wrong shapes, layer, chunk or section');
echo "OK   restart schedules only occupied detector states, six shapes across negative and positive sections\n";

// Inventory changes must wake readers without toggling the rail. The detector
// must hold the regular output until a complete recheck window expires.
$world = new RailTestWorld();
$world->setBlockAt(0, 1, 0, (clone $detector)->setActivated(false));
$world->setBlockAt(1, 1, 0, VanillaBlocks::STONE());
$world->setBlockAt(2, 1, 0, $comparator);
$cart = new RailTestChestCart($world, $position, Vector3::zero());
$world->entities = [$cart];
$cached = $world->getBlockAt(0, 1, 0);
$cached->onScheduledUpdate();
checkRail(!$cached->onEntityInside($cart), 'Stale detector reference survived activation');
checkRail($world->wakeups['0:1:0'] === 1, 'Active detector failed to maintain its timer');
$world->updates = [];
$cart->getInventory()->setItem(1, $dirt(64));
$world->getServer()->tick = 1;
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkRail(in_array([0, 1, 0], $world->updates, true) && in_array([1, 1, 0], $world->updates, true), 'Inventory change did not wake both readers');
$world->updates = [];
$world->getServer()->tick = 20;
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkRail($world->updates === [], 'Constant load caused unnecessary neighbour updates');
$world->entities = [];
$world->getServer()->tick = 21;
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkRail(in_array([1, 1, 0], $world->updates, true) && $world->getBlockAt(0, 1, 0)->isActivated(), 'Cart departure did not clear the remote reading independently');
$world->getServer()->tick = 40;
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
checkRail(!$world->getBlockAt(0, 1, 0)->isActivated(), 'The second pulse did not expire after 40 ticks');
echo "OK   direct and remote comparator wakeups, cart removal and two detector windows\n";

$world->entities = [$cart];
$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
$world->updates = [];
$world->setBlockAt(0, 1, 0, VanillaBlocks::AIR());
$listener->onBlockUpdate(new BlockUpdateEvent($world->getBlockAt(0, 1, 0)));
checkRail(in_array([1, 1, 0], $world->updates, true) && in_array([0, 0, 0], $world->updates, true), 'Replacement did not invalidate the remote reading and support');
$world->updates = [];
$listener->onBlockUpdate(new BlockUpdateEvent($world->getBlockAt(0, 1, 0)));
checkRail($world->updates === [], 'Removed detector kept invalidating unrelated blocks');
echo "OK   external detector removal clears comparator and support exactly once\n";
