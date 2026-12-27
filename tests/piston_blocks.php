<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Blocks\BlockPalette;
use Nexly\Blocks\Redstone\NexlyPiston;
use Nexly\Blocks\Redstone\NexlyPistonHead;
use Nexly\Blocks\Redstone\PistonRegistration;
use Nexly\Blocks\Redstone\PistonTransaction;
use Nexly\Blocks\Vanilla\WaterLayer;
use pocketmine\block\Air;
use pocketmine\block\Block;
use pocketmine\block\tile\Chest;
use pocketmine\block\tile\Comparator;
use pocketmine\block\tile\Container;
use pocketmine\block\tile\Hopper;
use pocketmine\block\tile\NormalFurnace;
use pocketmine\block\tile\Tile;
use pocketmine\block\VanillaBlocks;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\Location;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\network\mcpe\protocol\types\entity\EntityIds;
use pocketmine\network\mcpe\protocol\types\LevelSoundEvent;
use pocketmine\world\BlockTransaction;
use pocketmine\world\sound\Sound;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\format\PalettedBlockArray;
use pocketmine\world\format\SubChunk;
use pocketmine\world\World;

final class PistonTestWorld extends World
{
	private int $tick = 0;
	private array $schedule = [];
	public array $blocks = [];
	public ?Chunk $waterChunk = null;
	public array $tileChunks = [];
	public array $tiles = [];
	public array $drops = [];
	public array $sounds = [];
	public array $entities = [];
	public array $unloaded = [];
	public array $locked = [];
	public int $writes = 0;
	public ?int $failAtWrite = null;

	public function __construct() {}

	public function addSound(Vector3 $pos, Sound $sound, ?array $players = null) : void
	{
		foreach ($sound->encode($pos) as $packet) {
			$this->sounds[] = [$packet->sound, $packet->position];
		}
	}

	public function isLoaded() : bool { return true; }
	public function getDisplayName() : string { return 'Piston test world'; }
	public function isInWorld(int $x, int $y, int $z) : bool { return $y >= 0 && $y < 256; }
	public function isChunkLoaded(int $x, int $z) : bool { return !isset($this->unloaded["$x:$z"]); }
	public function isChunkLocked(int $x, int $z) : bool { return isset($this->locked["$x:$z"]); }
	public function getTileAt(int $x, int $y, int $z) : ?Tile
	{
		return $this->tiles["$x:$y:$z"] ?? $this->getChunk($x >> Chunk::COORD_BIT_SIZE, $z >> Chunk::COORD_BIT_SIZE)
			?->getTile($x & Chunk::COORD_MASK, $y, $z & Chunk::COORD_MASK);
	}

	public function getChunk(int $chunkX, int $chunkZ) : ?Chunk
	{
		if (!$this->isChunkLoaded($chunkX, $chunkZ)) {
			return null;
		}
		return $this->tileChunks["$chunkX:$chunkZ"] ?? ($chunkX === 0 && $chunkZ === 0 ? $this->waterChunk : null);
	}

	public function loadChunk(int $x, int $z) : ?Chunk
	{
		return $this->getChunk($x, $z);
	}

	public function addTile(Tile $tile) : void
	{
		$position = $tile->getPosition();
		$chunk = $this->getOrLoadChunkAtPosition($position) ?? throw new RuntimeException('Tile fixture requires a loaded chunk');
		$chunk->addTile($tile);
		$this->scheduleDelayedBlockUpdate($position->asVector3(), 1);
	}

	public function removeTile(Tile $tile) : void
	{
		$this->getOrLoadChunkAtPosition($tile->getPosition())?->removeTile($tile);
	}

	public function getBlockAt(int $x, int $y, int $z, bool $cached = true, bool $addToCache = true) : Block
	{
		$block = clone ($this->blocks["$x:$y:$z"] ?? VanillaBlocks::AIR());
		$block->position($this, $x, $y, $z);
		return $block;
	}

	public function setBlockAt(int $x, int $y, int $z, Block $block, bool $update = true) : void
	{
		$stored = clone $block;
		$chunkX = $x >> Chunk::COORD_BIT_SIZE;
		$chunkZ = $z >> Chunk::COORD_BIT_SIZE;
		if (isset($this->tileChunks["$chunkX:$chunkZ"])) {
			$stored->position($this, $x, $y, $z);
			$stored->writeStateToWorld();
		}
		$this->blocks["$x:$y:$z"] = $stored;
		if (++$this->writes === $this->failAtWrite) {
			throw new RuntimeException('interrupted write');
		}
		foreach ($this->getChunkListeners($chunkX, $chunkZ) as $listener) {
			$listener->onBlockChanged(new Vector3($x, $y, $z));
		}
	}

	public function getNearbyEntities(AxisAlignedBB $bb, ?Entity $entity = null) : array
	{
		return array_filter($this->entities, static fn(Entity $other) : bool => $other !== $entity && $bb->intersectsWith($other->getBoundingBox()));
	}

	public function getCollisionBlocks(AxisAlignedBB $bb, bool $targetFirst = false) : array
	{
		$blocks = [];
		foreach (array_keys($this->blocks) as $cell) {
			[$x, $y, $z] = array_map(intval(...), explode(':', $cell));
			$block = $this->getBlockAt($x, $y, $z);
			foreach ($block->getCollisionBoxes() as $shape) {
				if ($bb->intersectsWith($shape)) {
					if ($targetFirst) {
						return [$block];
					}
					$blocks[] = $block;
					break;
				}
			}
		}
		return $blocks;
	}

	public function onEntityMoved(Entity $entity) : void {}

	public function dropItem(Vector3 $source, pocketmine\item\Item $item, ?Vector3 $motion = null, int $delay = 10) : ?pocketmine\entity\object\ItemEntity
	{
		$this->drops[] = $item;
		return null;
	}

	public function scheduleDelayedBlockUpdate(Vector3 $position, int $delay) : void
	{
		$this->schedule["$position->x:$position->y:$position->z"] ??= [$this->tick + $delay, $position];
	}

	public function advance() : void
	{
		++$this->tick;
		foreach ($this->schedule as $key => [$tick, $position]) {
			if ($tick <= $this->tick) {
				unset($this->schedule[$key]);
				$this->getBlock($position)->onScheduledUpdate();
			}
		}
	}

	public function scheduled() : bool { return $this->schedule !== []; }
}

final class PistonTestEntity extends Entity
{
	public function __construct(PistonTestWorld $world, Vector3 $position, ?Vector3 $motion = null)
	{
		$this->id = self::nextRuntimeId();
		$this->location = Location::fromObject($position, $world);
		$this->motion = $motion ?? Vector3::zero();
		$this->size = $this->getInitialSizeInfo();
		$this->recalculateBoundingBox();
	}

	public function __destruct() {}
	public static function getNetworkTypeId() : string { return EntityIds::PIG; }
	protected function getInitialSizeInfo() : EntitySizeInfo { return new EntitySizeInfo(0.5, 0.5); }
	protected function getInitialDragMultiplier() : float { return 0.0; }
	protected function getInitialGravity() : float { return 0.0; }
}

function checkPistonBlocks(bool $condition, string $message) : void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function powerPiston(PistonTestWorld $world, bool $powered = true) : void
{
	$world->blocks['0:64:1'] = $powered ? VanillaBlocks::REDSTONE() : VanillaBlocks::AIR();
	$world->getBlockAt(0, 64, 0)->onNearbyBlockChange();
}

$registered = PistonRegistration::register('pistontest:piston', 'pistontest:sticky_piston', 'pistontest:piston_head', honeyTypeId: \pocketmine\block\BlockTypeIds::HONEYCOMB, creative: false);
BlockPalette::getInstance()->apply();
$base = $registered['base']->paletteBlock('pistontest:piston');
$sticky = $registered['base']->paletteBlock('pistontest:sticky_piston');
$head = $registered['head']->paletteBlock('pistontest:piston_head');
checkPistonBlocks($base instanceof NexlyPiston && $sticky instanceof NexlyPiston && $head instanceof NexlyPistonHead, 'Registration yields the two block classes');
checkPistonBlocks(!$base->isSticky() && $sticky->isSticky() && $base->getTypeId() === $sticky->getTypeId(), 'Both bases share a runtime block type');
$stickyItem = StringToItemParser::getInstance()->parse('pistontest:sticky_piston');
checkPistonBlocks(StringToItemParser::getInstance()->parse('pistontest:piston_head') === null, 'The head has no independent inventory item');
checkPistonBlocks($stickyItem?->getBlock()->isSticky() === true && !$head->canBePlaced(), 'Only the base is placeable and the sticky item preserves its variant');
$serializer = GlobalBlockStateHandlers::getSerializer();
$deserializer = GlobalBlockStateHandlers::getDeserializer();
foreach ([[$base, 24], [$head, 12]] as [$prototype, $expected]) {
	$count = 0;
	foreach ($prototype->generateStatePermutations() as $state) {
		$data = $serializer->serializeBlock($state);
		checkPistonBlocks($deserializer->deserialize($data) === $state->getStateId(), 'Piston block state round-trips');
		++$count;
	}
	checkPistonBlocks($count === $expected, 'All six facings and two variants are registered');
}

$world = new PistonTestWorld();
$position = new Vector3(0, 64, 0);
$replace = $world->getBlock($position);
$base->position($world, 0, 64, 0);
$placement = new BlockTransaction($world);
checkPistonBlocks($base->canBePlacedAt($replace, Vector3::zero(), Facing::EAST, false), 'The base is placeable without an attached support block');
checkPistonBlocks(!$head->canBePlacedAt($replace, Vector3::zero(), Facing::EAST, false), 'The head cannot be placed independently');
checkPistonBlocks($base->place($placement, $base->asItem(), $replace, $replace, Facing::EAST, Vector3::zero()), 'Base placement builds a transaction');
checkPistonBlocks($placement->apply() && $world->getBlock($position)->getFacing() === Facing::EAST, 'Placement sets the extension direction');
$world->blocks['1:64:0'] = VanillaBlocks::REDSTONE();
$world->getBlock($position)->onPostPlace();
checkPistonBlocks(!$world->scheduled(), 'The front face does not activate the piston');
$world->blocks['1:64:0'] = VanillaBlocks::STONE();
powerPiston($world);
$world->advance();
checkPistonBlocks(!$world->getBlock($position)->isExtended(), 'Extension waits two game ticks');
checkPistonBlocks($world->sounds === [], 'No sound before extension');
$world->advance();
checkPistonBlocks($world->getBlock($position)->isExtended(), 'Base extends');
checkPistonBlocks($world->getBlockAt(1, 64, 0) instanceof NexlyPistonHead && $world->getBlockAt(2, 64, 0)->isSameState(VanillaBlocks::STONE()), 'Extension writes its own head and moves the block');
powerPiston($world, false);
$world->advance();
$world->advance();
checkPistonBlocks(!$world->getBlock($position)->isExtended() && $world->getBlockAt(1, 64, 0) instanceof Air, 'Standard retraction only removes the head');
$center = $position->add(0.5, 0.5, 0.5);
checkPistonBlocks($world->sounds == [[LevelSoundEvent::PISTON_OUT, $center], [LevelSoundEvent::PISTON_IN, $center]], 'One centered Bedrock sound per completed movement');

foreach (Facing::ALL as $facing) {
	$world = new PistonTestWorld();
	$world->blocks['0:64:0'] = (clone $base)->setFacing($facing);
	$headPosition = $position->getSide($facing);
	$entityPosition = $headPosition->add(0.5, 0.25, 0.5);
	$entity = new PistonTestEntity($world, $entityPosition);
	$world->entities = [$entity];
	$power = $position->getSide(Facing::opposite($facing));
	$world->blocks["$power->x:$power->y:$power->z"] = VanillaBlocks::REDSTONE();
	$world->getBlock($position)->onNearbyBlockChange();
	$world->advance();
	$world->advance();
	[$dx, $dy, $dz] = Facing::OFFSET[$facing];
	$expected = $entityPosition->add(0.75 * $dx, 0.75 * $dy, 0.75 * $dz);
	checkPistonBlocks($world->getBlock($headPosition) instanceof NexlyPistonHead && $entity->getPosition()->distance($expected) < 0.00001,
		'The extending head pushes the entity to its front face when facing ' . Facing::toString($facing));
	checkPistonBlocks(($world->updateEntities[$entity->getId()] ?? null) === $entity, 'A pushed entity is scheduled for an update');
}

foreach ([1.5, 1.75] as $entityX) {
	$world = new PistonTestWorld();
	$world->blocks['0:64:0'] = (clone $base)->setFacing(Facing::EAST);
	$world->blocks['2:64:0'] = VanillaBlocks::STONE();
	$entity = new PistonTestEntity($world, new Vector3($entityX, 64.25, 0.5));
	$world->entities = [$entity];
	powerPiston($world);
	$world->advance();
	$world->advance();
	checkPistonBlocks($world->getBlock($position)->isExtended() && $world->getBlockAt(1, 64, 0) instanceof NexlyPistonHead,
		'The piston extends even when an obstacle limits the entity movement');
	checkPistonBlocks($entity->getPosition()->distance(new Vector3(1.75, 64.25, 0.5)) < 0.00001,
		'An entity against the obstacle cannot be pushed through it');
}

$world = new PistonTestWorld();
$world->blocks['0:64:0'] = (clone $sticky)->setFacing(Facing::EAST);
$world->blocks['1:64:0'] = VanillaBlocks::STONE();
$entityPosition = new Vector3(2.35, 64.25, 0.5);
$stoneTarget = new PistonTestEntity($world, $entityPosition);
$unaffectedPosition = new Vector3(2.35, 64.25, 1.5);
$unaffected = new PistonTestEntity($world, $unaffectedPosition);
$world->entities = [$stoneTarget, $unaffected];
$world->blocks['2:64:0'] = VanillaBlocks::OBSIDIAN();
powerPiston($world);
$world->advance();
$world->advance();
checkPistonBlocks($world->writes === 0 && $world->sounds === [] && $stoneTarget->getPosition()->equals($entityPosition),
	'An obsidian-blocked extension performs no writes, entity movement, or sound');
$world->blocks['2:64:0'] = VanillaBlocks::CHEST();
powerPiston($world);
$world->advance();
$world->advance();
checkPistonBlocks($world->writes === 0 && $world->sounds === [] && $stoneTarget->getPosition()->equals($entityPosition),
	'A chest with a missing tile prevents block writes, entity movement, and sound');
unset($world->blocks['2:64:0']);
$world->tiles['2:64:0'] = new Comparator($world, new Vector3(2, 64, 0));
powerPiston($world);
$world->advance();
$world->advance();
checkPistonBlocks($world->writes === 0 && $world->sounds === [] && $stoneTarget->getPosition()->equals($entityPosition),
	'An unexpected live tile in air prevents block writes, entity movement, and sound');
unset($world->tiles['2:64:0']);
powerPiston($world);
$world->advance();
$world->advance();
checkPistonBlocks($world->getBlockAt(1, 64, 0)->isSticky(), 'Sticky base uses a sticky head');
checkPistonBlocks(abs($stoneTarget->getBoundingBox()->minX - 3.0) < 0.00001, 'The moved stone pushes an entity from x=2.1 to its leading face at x=3.0');
checkPistonBlocks($unaffected->getPosition()->equals($unaffectedPosition), 'An entity in an untouched cell keeps its position');
powerPiston($world, false);
$world->advance();
$world->advance();
checkPistonBlocks($world->getBlockAt(1, 64, 0)->isSameState(VanillaBlocks::STONE()) && $world->getBlockAt(2, 64, 0) instanceof Air, 'Sticky retraction pulls into the former head cell');

powerPiston($world);
$world->advance();
$world->advance();
$placedHead = $world->getBlockAt(1, 64, 0);
checkPistonBlocks($placedHead->getAffectedBlocks()[0] instanceof NexlyPiston, 'Breaking its head targets its own base');
checkPistonBlocks($placedHead->onBreak(VanillaItems::AIR()) && $world->getBlock($position) instanceof Air && $world->getBlockAt(1, 64, 0) instanceof Air, 'Breaking the head removes the pair without touching the pushed block');

$world->blocks['0:64:0'] = (clone $sticky)->setFacing(Facing::EAST)->setExtended(true);
$world->blocks['1:64:0'] = VanillaBlocks::CHEST();
powerPiston($world, false);
$world->advance();
$world->advance();
checkPistonBlocks($world->getBlockAt(1, 64, 0)->isSameState(VanillaBlocks::CHEST()) && !$world->getBlock($position)->isExtended(), 'A foreign block in the head position is preserved');
$world->blocks['1:64:0'] = (clone $head)->setFacing(Facing::EAST)->setSticky(true);
$world->getBlockAt(1, 64, 0)->onNearbyBlockChange();
checkPistonBlocks($world->getBlockAt(1, 64, 0) instanceof Air && $world->getBlock($position) instanceof NexlyPiston, 'An orphan head removes only itself');

$world = new PistonTestWorld();
$world->blocks['0:64:0'] = (clone $base)->setFacing(Facing::WEST);
$world->blocks['-1:64:0'] = VanillaBlocks::SLIME();
$entity = new PistonTestEntity($world, new Vector3(-1.35, 64.25, 0.5), new Vector3(0.2, 0.3, -0.4));
$world->entities = [$entity];
powerPiston($world);
$world->advance();
$world->advance();
checkPistonBlocks(abs($entity->getBoundingBox()->maxX + 2.0) < 0.00001, 'A moving slime block pushes the intersecting entity');
checkPistonBlocks($entity->getMotion()->equals(new Vector3(-1.0, 0.3, -0.4)), 'Slime launches the entity at unit speed along the piston axis and preserves transverse velocity');

$world = new PistonTestWorld();
$world->blocks['14:64:0'] = (clone $base)->setFacing(Facing::EAST);
$world->blocks['14:64:1'] = VanillaBlocks::REDSTONE();
$world->blocks['15:64:0'] = VanillaBlocks::STONE();
$world->unloaded['1:0'] = true;
$world->getBlockAt(14, 64, 0)->onNearbyBlockChange();
$world->advance();
$world->advance();
checkPistonBlocks($world->writes === 0, 'An unloaded destination chunk is never written or loaded');
unset($world->unloaded['1:0']);
$world->locked['1:0'] = true;
$world->getBlockAt(14, 64, 0)->onNearbyBlockChange();
$world->advance();
$world->advance();
checkPistonBlocks($world->writes === 0, 'A locked destination chunk preserves the entire line');
$world->blocks['0:255:0'] = (clone $base)->setFacing(Facing::UP);
$world->blocks['0:255:1'] = VanillaBlocks::REDSTONE();
$world->getBlockAt(0, 255, 0)->onNearbyBlockChange();
checkPistonBlocks(!$world->scheduled(), 'An out-of-world head does not schedule an extension');

$world->blocks['1:64:0'] = VanillaBlocks::STONE();
$world->blocks['2:64:0'] = VanillaBlocks::STONE();
$action = new PistonTransaction($world);
$action->read(new Vector3(1, 64, 0));
$action->read(new Vector3(2, 64, 0));
$action->replace(new Vector3(1, 64, 0), VanillaBlocks::AIR());
$action->replace(new Vector3(2, 64, 0), VanillaBlocks::AIR());
$world->blocks['2:64:0'] = VanillaBlocks::OBSIDIAN();
checkPistonBlocks(!$action->apply() && $world->getBlockAt(1, 64, 0)->isSameState(VanillaBlocks::STONE()), 'Transaction validates all expected states before the first write');

$world = new PistonTestWorld();
$world->blocks['0:64:0'] = (clone $base)->setFacing(Facing::EAST);
$world->blocks['1:64:0'] = VanillaBlocks::DANDELION();
powerPiston($world);
$world->advance();
$world->advance();
checkPistonBlocks($world->getBlockAt(1, 64, 0) instanceof NexlyPistonHead && count($world->drops) === 1,
	'Breaking a push-fragile block drops its item after extension');

$airId = VanillaBlocks::AIR()->getStateId();
$waterId = VanillaBlocks::WATER()->getStateId();
foreach ([1, 2] as $waterX) {
	$world = new PistonTestWorld();
	$world->blocks['0:64:0'] = (clone $base)->setFacing(Facing::EAST);
	$world->blocks['1:64:0'] = VanillaBlocks::OAK_SLAB();
	$primary = new PalettedBlockArray($airId);
	$primary->set(1, 0, 0, $world->blocks['1:64:0']->getStateId());
	$liquid = new PalettedBlockArray($airId);
	$liquid->set($waterX, 0, 0, $waterId);
	$world->waterChunk = new Chunk([4 => new SubChunk($airId, [$primary, $liquid], new PalettedBlockArray(1))], true);
	powerPiston($world);
	$world->advance();
	$world->advance();
	checkPistonBlocks($world->writes === 0, 'Liquid in the source or destination prevents any extension writes');
	checkPistonBlocks(WaterLayer::get($world->getBlockAt($waterX, 64, 0)->getPosition())?->getStateId() === $waterId,
		'A refused movement preserves the existing liquid layer');
}

$liquid->set(2, 0, 0, $airId);
$action = new PistonTransaction($world);
$action->read(new Vector3(1, 64, 0));
$action->read(new Vector3(2, 64, 0));
$action->replace(new Vector3(1, 64, 0), VanillaBlocks::AIR());
$action->replace(new Vector3(2, 64, 0), VanillaBlocks::OAK_SLAB());
$liquid->set(2, 0, 0, $waterId);
checkPistonBlocks(!$action->apply() && $world->writes === 0, 'A liquid-only destination change invalidates a prepared transaction');

$world->blocks['0:64:0'] = (clone $sticky)->setFacing(Facing::EAST)->setExtended(true);
$world->blocks['1:64:0'] = (clone $head)->setFacing(Facing::EAST)->setSticky(true);
$world->blocks['2:64:0'] = VanillaBlocks::OAK_SLAB();
$primary->set(1, 0, 0, $world->blocks['1:64:0']->getStateId());
$primary->set(2, 0, 0, $world->blocks['2:64:0']->getStateId());
powerPiston($world, false);
$world->advance();
$world->advance();
checkPistonBlocks(!$world->getBlockAt(0, 64, 0)->isExtended() && $world->getBlockAt(1, 64, 0) instanceof Air,
	'A sticky piston can retract without pulling a waterlogged block');
$immovableWaterlogged = $world->getBlockAt(2, 64, 0);
checkPistonBlocks($immovableWaterlogged->isSameState(VanillaBlocks::OAK_SLAB())
	&& WaterLayer::get($immovableWaterlogged->getPosition())?->getStateId() === $waterId,
	'Retraction preserves both layers of the waterlogged block');

// An entity straddling a slime and a stone may be in both swept volumes.
// It must neither move twice nor impart its impulse to the next stone contact.
foreach ([false, true] as $reverse) {
	$world = new PistonTestWorld();
	$world->blocks['0:64:0'] = (clone $base)->setFacing(Facing::EAST);
	$world->blocks['1:64:0'] = VanillaBlocks::SLIME();
	$world->blocks['1:64:-1'] = VanillaBlocks::STONE();
	$both = new PistonTestEntity($world, new Vector3(2.375, 64.25, 0));
	$plain = new PistonTestEntity($world, new Vector3(2.375, 64.25, -0.5));
	$world->entities = $reverse ? [$plain, $both] : [$both, $plain];
	powerPiston($world);
	$world->advance();
	$world->advance();
	checkPistonBlocks($world->getBlockAt(2, 64, -1)->isSameState(VanillaBlocks::STONE())
		&& $both->getPosition()->x === 3.25 && $plain->getPosition()->x === 3.25, 'A contact across two moving faces is displaced only once');
	checkPistonBlocks($both->getMotion()->equals(new Vector3(1, 0, 0)) && $plain->getMotion()->equals(Vector3::zero()),
		'The neighbouring stone does not inherit the slime impulse, regardless of iteration order');
}

$world = new PistonTestWorld();
$world->blocks['0:64:0'] = (clone $base)->setFacing(Facing::EAST);
$world->blocks['1:64:0'] = VanillaBlocks::OAK_FENCE();
$overhang = new PistonTestEntity($world, new Vector3(2.0, 65.125, 0.5));
$miss = new PistonTestEntity($world, new Vector3(2.0, 65.6, 0.5));
$world->entities = [$overhang, $miss];
powerPiston($world);
$world->advance();
$world->advance();
checkPistonBlocks($overhang->getPosition()->x > 2.0 && $miss->getPosition()->x === 2.0, 'Only the actual fence shape above the cell pushes an entity');

$world = new PistonTestWorld();
$world->blocks['14:64:0'] = (clone $base)->setFacing(Facing::EAST);
$world->blocks['13:64:0'] = VanillaBlocks::REDSTONE();
$world->unloaded['1:0'] = true;
$edge = new PistonTestEntity($world, new Vector3(15.5, 64.5, 0.5));
$world->entities = [$edge];
$world->getBlockAt(14, 64, 0)->onScheduledUpdate();
checkPistonBlocks($world->getBlockAt(14, 64, 0)->isExtended() && $edge->getBoundingBox()->maxX <= 16,
	'Entity displacement cannot push into unloaded terrain');

// Use a known solid as the configured honey marker. Only a rider on the top surface travels.
$world = new PistonTestWorld();
$world->blocks['0:64:0'] = (clone $sticky)->setFacing(Facing::EAST);
$world->blocks['1:64:0'] = VanillaBlocks::HONEYCOMB();
$rider = new PistonTestEntity($world, new Vector3(1.5, 65, 0.5));
$jumping = new PistonTestEntity($world, new Vector3(1.5, 65, 0.5), new Vector3(0, 0.1, 0));
$side = new PistonTestEntity($world, new Vector3(1.5, 64.25, 1.25));
$world->entities = [$rider, $jumping, $side];
powerPiston($world);
$world->advance();
$world->advance();
checkPistonBlocks($rider->getPosition()->x === 2.5 && $rider->isOnGround() && $rider->getMotion()->equals(Vector3::zero()),
	'Top contact follows the configured honey surface without a launch');
checkPistonBlocks($jumping->getPosition()->x === 1.5 && $side->getPosition()->x === 1.5, 'Jumping and side contacts do not travel');
powerPiston($world, false);
$world->advance();
$world->advance();
checkPistonBlocks($rider->getPosition()->x === 1.5 && $rider->isOnGround(), 'A sticky return carries the rider back exactly one block');

// If a previous callback moved the entity, an obsolete contact cannot move it again.
$world = new PistonTestWorld();
$target = new PistonTestEntity($world, new Vector3(1.5, 64.25, 0.5));
$world->entities = [$target];
$pending = \Nexly\Blocks\Redstone\PistonDisplacement::collect($world, $position, Facing::EAST, true, []);
$target->boundingBox->offset(1, 0, 0);
$pending->apply();
checkPistonBlocks(!isset($world->updateEntities[$target->getId()]) && $target->getPosition()->x === 1.5, 'Changed entity bounds invalidate a queued movement');

final class PistonTestSession extends pocketmine\network\mcpe\NetworkSession
{
	/** @var list<pocketmine\network\mcpe\protocol\ClientboundPacket> */
	public array $sent = [];

	public function __construct(pocketmine\player\Player $player)
	{
		(new ReflectionProperty(parent::class, 'player'))->setValue($this, $player);
	}

	public function sendDataPacket(pocketmine\network\mcpe\protocol\ClientboundPacket $packet, bool $immediate = false) : bool
	{
		$this->sent[] = $packet;
		return true;
	}
}

final class PistonTestPlayer extends pocketmine\player\Player
{
	public function __construct(PistonTestWorld $world, Vector3 $position, Vector3 $motion, pocketmine\player\GameMode $mode)
	{
		$this->id = self::nextRuntimeId();
		$this->location = Location::fromObject($position, $world);
		$this->motion = $motion;
		$this->fallDistance = 3.5;
		$this->size = $this->getInitialSizeInfo();
		$this->recalculateBoundingBox();
		$this->gamemode = $mode;
		$this->networkSession = new PistonTestSession($this);
	}

	public function __destruct() {}

	public function teleport(Vector3 $pos, ?float $yaw = null, ?float $pitch = null) : bool
	{
		throw new RuntimeException('Piston displacement must not teleport the player');
	}
}

$world = new PistonTestWorld();
$world->blocks['0:64:0'] = (clone $base)->setFacing(Facing::EAST);
$playerPosition = new Vector3(1.5, 64.25, 0.5);
$playerMotion = new Vector3(0.1, -0.5, 0.2);
$player = new PistonTestPlayer($world, $playerPosition, $playerMotion, pocketmine\player\GameMode::SURVIVAL);
$spectator = new PistonTestPlayer($world, $playerPosition, $playerMotion, pocketmine\player\GameMode::SPECTATOR);
$player->onGround = true;
$world->entities = [$player, $spectator];
powerPiston($world);
$world->advance();
$world->advance();

$expectedPosition = new Vector3(2.3, 64.25, 0.5);
$packets = $player->getNetworkSession()->sent;
$packet = $packets[0] ?? null;
checkPistonBlocks($player->getPosition()->distance($expectedPosition) < 0.00001
	&& count($packets) === 1 && $packet instanceof pocketmine\network\mcpe\protocol\MovePlayerPacket
	&& $packet->mode === pocketmine\network\mcpe\protocol\MovePlayerPacket::MODE_RESET && $packet->actorRuntimeId === $player->getId()
	&& $packet->position->distance($expectedPosition->add(0, 1.621, 0)) < 0.00001,
	'The displaced player receives a single reset movement packet with the client offset');
checkPistonBlocks(!$player->isOnGround() && !$packet->onGround, 'Player and movement packet lose ground contact over empty space');
checkPistonBlocks($player->getMotion()->equals($playerMotion) && $player->fallDistance === 3.5,
	'Piston displacement preserves player velocity and fall distance');
checkPistonBlocks($spectator->getPosition()->equals($playerPosition) && $spectator->getNetworkSession()->sent === [],
	'Spectators keep their position and receive no movement packet');

function pistonContainerWorld(NexlyPiston $piston) : PistonTestWorld
{
	$world = new PistonTestWorld();
	$world->blocks['0:64:0'] = (clone $piston)->setFacing(Facing::EAST);
	$world->tileChunks['0:0'] = new Chunk([], true);
	return $world;
}

function checkPistonInventory(Container $tile, array $expected) : void
{
	$items = $tile->getRealInventory()->getContents();
	checkPistonBlocks(array_keys($items) === array_keys($expected), 'The relocated inventory contains exactly the expected slots');
	foreach ($expected as $slot => $item) {
		checkPistonBlocks($items[$slot]->equalsExact($item), "The item in relocated inventory slot $slot is preserved");
	}
}

$world = pistonContainerWorld($base);
$world->blocks['1:64:0'] = VanillaBlocks::CHEST();
$world->blocks['2:64:0'] = VanillaBlocks::CHEST();
$rearChest = new Chest($world, new Vector3(1, 64, 0));
$frontChest = new Chest($world, new Vector3(2, 64, 0));
$rearChest->setName('Rear chest');
$frontChest->setName('Front chest');
$frontChest->readSaveData(CompoundTag::create()->setString(Container::TAG_LOCK, 'Front key'));
$rearItems = [1 => VanillaItems::DIAMOND()->setCount(3), 26 => VanillaItems::STICK()];
$frontItems = [0 => VanillaItems::GOLD_INGOT(), 7 => VanillaItems::EMERALD()->setCount(6)];
$rearChest->getRealInventory()->setContents($rearItems);
$frontChest->getRealInventory()->setContents($frontItems);
$world->tileChunks['0:0']->addTile($rearChest);
$world->tileChunks['0:0']->addTile($frontChest);
powerPiston($world);
$world->advance();
$world->advance();

$rearMoved = $world->getTileAt(2, 64, 0);
$frontMoved = $world->getTileAt(3, 64, 0);
checkPistonBlocks($world->getBlockAt(1, 64, 0) instanceof NexlyPistonHead && $world->getTileAt(1, 64, 0) === null
	&& $world->getBlockAt(2, 64, 0)->isSameState(VanillaBlocks::CHEST()) && $world->getBlockAt(3, 64, 0)->isSameState(VanillaBlocks::CHEST())
	&& count($world->tileChunks['0:0']->getTiles()) === 2 && $world->drops === [],
	'An identical-state chest line leaves exactly two relocated containers and drops no items');
checkPistonBlocks($rearMoved instanceof Chest && $frontMoved instanceof Chest && !$rearMoved->isPaired() && !$frontMoved->isPaired()
	&& $rearMoved->getName() === 'Rear chest' && $frontMoved->getName() === 'Front chest'
	&& $rearMoved->canOpenWith('') && !$frontMoved->canOpenWith('') && $frontMoved->canOpenWith('Front key'),
	'Each chest keeps its name and lock, including the unlocked chest entering a formerly locked cell');
checkPistonInventory($rearMoved, $rearItems);
checkPistonInventory($frontMoved, $frontItems);

$world = pistonContainerWorld($sticky);
$world->blocks['1:64:0'] = VanillaBlocks::CHEST();
$chest = new Chest($world, new Vector3(1, 64, 0));
$chest->setName('Sticky chest');
$chest->getRealInventory()->setContents($rearItems);
$world->tileChunks['0:0']->addTile($chest);
foreach ([true, false] as $powered) {
	powerPiston($world, $powered);
	$world->advance();
	$world->advance();
	$chestX = $powered ? 2 : 1;
	$moved = $world->getTileAt($chestX, 64, 0);
	checkPistonBlocks($world->getBlockAt(0, 64, 0)->isExtended() === $powered && $moved instanceof Chest && $moved->getName() === 'Sticky chest'
		&& $world->getTileAt(3 - $chestX, 64, 0) === null && count($world->tileChunks['0:0']->getTiles()) === 1,
		'A sticky piston moves a single chest and its tile on both strokes');
	checkPistonInventory($moved, $rearItems);
}

$world = pistonContainerWorld($base);
$world->blocks['1:64:0'] = VanillaBlocks::FURNACE();
$world->blocks['2:64:0'] = VanillaBlocks::HOPPER();
$furnace = new NormalFurnace($world, new Vector3(1, 64, 0));
$hopper = new Hopper($world, new Vector3(2, 64, 0));
$furnaceItems = [0 => VanillaItems::RAW_IRON()->setCount(4), 1 => VanillaItems::COAL()->setCount(2), 2 => VanillaItems::IRON_INGOT()];
$furnace->readSaveData(CompoundTag::create()->setTag(Container::TAG_ITEMS, new ListTag([
	$furnaceItems[0]->nbtSerialize(0), $furnaceItems[1]->nbtSerialize(1), $furnaceItems[2]->nbtSerialize(2),
])));
$hopperItems = [2 => VanillaItems::DIAMOND()->setCount(2), 4 => VanillaItems::EMERALD()];
$hopper->getRealInventory()->setContents($hopperItems);
$world->tileChunks['0:0']->addTile($furnace);
$world->tileChunks['0:0']->addTile($hopper);
powerPiston($world);
$world->advance();
$world->advance();
$furnaceMoved = $world->getTileAt(2, 64, 0);
$hopperMoved = $world->getTileAt(3, 64, 0);
checkPistonBlocks($furnaceMoved instanceof NormalFurnace && $hopperMoved instanceof Hopper && $world->getTileAt(1, 64, 0) === null
	&& count($world->tileChunks['0:0']->getTiles()) === 2, 'The pushed furnace and hopper each have a tile of the correct class');
checkPistonInventory($furnaceMoved, $furnaceItems);
checkPistonInventory($hopperMoved, $hopperItems);

foreach (['missing', 'wrong class', 'viewed', 'incomplete pair'] as $invalid) {
	$world = pistonContainerWorld($base);
	$world->blocks['1:64:0'] = VanillaBlocks::CHEST();
	$tilePosition = new Vector3(1, 64, 0);
	$chest = match ($invalid) {
		'missing' => null,
		'wrong class' => new Hopper($world, $tilePosition),
		default => new Chest($world, $tilePosition),
	};
	if ($chest !== null) {
		$world->tileChunks['0:0']->addTile($chest);
	}
	$viewer = null;
	if ($invalid === 'viewed') {
		$viewer = new PistonTestPlayer($world, $playerPosition, Vector3::zero(), pocketmine\player\GameMode::SURVIVAL);
		$chest->getRealInventory()->onOpen($viewer);
	} elseif ($invalid === 'incomplete pair') {
		$chest->readSaveData(CompoundTag::create()->setInt(Chest::TAG_PAIRX, 1)->setInt(Chest::TAG_PAIRZ, 1));
		checkPistonBlocks($chest->isPaired() && $chest->getPair() === null, 'The incomplete chest pair fixture points to an absent tile');
	}
	$soundsBefore = $world->sounds;
	powerPiston($world);
	$world->advance();
	$world->advance();
	$refused = $world->writes === 0 && $world->sounds === $soundsBefore && $world->drops === []
		&& $world->getTileAt(1, 64, 0) === $chest && $world->getTileAt(2, 64, 0) === null;
	if ($viewer !== null) {
		$refused = $refused && in_array($viewer, $chest->getRealInventory()->getViewers(), true);
		$chest->getRealInventory()->onClose($viewer);
	}
	checkPistonBlocks($refused, 'The piston refuses to move a chest with a ' . $invalid . ' tile fixture');
}

final class PistonObserver implements \pocketmine\world\ChunkListener
{
	public int $calls = 0;

	public function __construct(private Closure $callback) {}

	public function onChunkChanged(int $chunkX, int $chunkZ, Chunk $chunk) : void {}
	public function onChunkLoaded(int $chunkX, int $chunkZ, Chunk $chunk) : void {}
	public function onChunkUnloaded(int $chunkX, int $chunkZ, Chunk $chunk) : void {}
	public function onChunkPopulated(int $chunkX, int $chunkZ, Chunk $chunk) : void {}

	public function onBlockChanged(Vector3 $block) : void
	{
		++$this->calls;
		($this->callback)($this, $block);
	}
}

foreach (['observe', 'break after commit', 'fail before commit'] as $case) {
	$world = pistonContainerWorld($base);
	$world->blocks['1:64:0'] = VanillaBlocks::CHEST();
	$cargo = new Chest($world, new Vector3(1, 64, 0));
	$cargo->getInventory()->setItem(3, VanillaItems::DIAMOND());
	$world->tileChunks['0:0']->addTile($cargo);
	$watch = new PistonObserver(static function (PistonObserver $observer) use ($world, $case) : void {
		$target = $world->getTileAt(2, 64, 0);
		checkPistonBlocks($world->getBlockAt(0, 64, 0)->isExtended()
			&& $world->getBlockAt(1, 64, 0) instanceof NexlyPistonHead && $world->getTileAt(1, 64, 0) === null
			&& $target instanceof Chest && $target->getInventory()->getItem(3)->equalsExact(VanillaItems::DIAMOND()),
			'Listeners only observe the complete block and inventory transaction');
		if ($case === 'break after commit') {
			$world->unregisterChunkListener($observer, 0, 0);
			$target->onBlockDestroyed();
			$world->setBlockAt(2, 64, 0, VanillaBlocks::AIR());
			throw new RuntimeException('external break');
		}
	});
	$world->registerChunkListener($watch, 0, 0);
	if ($case === 'fail before commit') {
		$world->failAtWrite = 2;
	}
	$error = null;
	try {
		powerPiston($world);
		$world->advance();
		$world->advance();
	} catch (RuntimeException $exception) {
		$error = $exception->getMessage();
	}
	if ($case === 'observe') {
		checkPistonBlocks($watch->calls === 3 && $error === null && $world->drops === [], 'Three final block notifications, no intermediate updates');
	} elseif ($case === 'break after commit') {
		checkPistonBlocks($error === 'external break' && $watch->calls === 1 && count($world->drops) === 1
			&& $world->drops[0]->equalsExact(VanillaItems::DIAMOND()) && $world->tileChunks['0:0']->getTiles() === []
			&& $world->getBlockAt(0, 64, 0)->isExtended(), 'A post-commit break followed by an exception cannot recreate a dropped stack');
	} else {
		checkPistonBlocks($error === 'interrupted write' && $watch->calls === 0 && $world->getTileAt(1, 64, 0) === $cargo
			&& !$cargo->isClosed() && !$world->getBlockAt(0, 64, 0)->isExtended() && $world->getTileAt(2, 64, 0) === null
			&& $world->getBlockAt(2, 64, 0) instanceof Air && $world->drops === [] && $world->sounds === []
			&& $cargo->getInventory()->getItem(3)->equalsExact(VanillaItems::DIAMOND())
			&& in_array($watch, $world->getChunkListeners(0, 0), true), 'Rollback restores the synchronized tile index and all listeners');
	}
}

$world = pistonContainerWorld($base);
$world->blocks['1:64:0'] = VanillaBlocks::CHEST();
$cargo = new Chest($world, new Vector3(1, 64, 0));
$world->tileChunks['0:0']->addTile($cargo);
$from = new Vector3(1, 64, 0);
$to = $from->east();
$action = new PistonTransaction($world);
$snapshot = $action->read($from);
$action->read($to);
$action->replace($from, VanillaBlocks::AIR());
$action->move($from, $to, $snapshot);
$cargo->getInventory()->setItem(0, VanillaItems::GOLD_INGOT());
checkPistonBlocks(!$action->apply() && $world->writes === 0 && $world->getTile($from) === $cargo
	&& $cargo->getInventory()->getItem(0)->equalsExact(VanillaItems::GOLD_INGOT()),
	'An inventory-only change invalidates a prepared transaction');

// An unsupported plugin item must not become air or crash a scheduled world update.
$world = pistonContainerWorld($base);
$world->blocks['1:64:0'] = VanillaBlocks::CHEST();
$chest = new Chest($world, new Vector3(1, 64, 0));
$world->tileChunks['0:0']->addTile($chest);
$unknown = new \pocketmine\item\Item(new \pocketmine\item\ItemIdentifier(\pocketmine\item\ItemTypeIds::newId()), 'Unregistered test item');
$chest->getRealInventory()->setItem(0, $unknown);
powerPiston($world);
$world->advance();
$world->advance();
checkPistonBlocks($world->writes === 0 && $world->getTileAt(1, 64, 0) === $chest && $chest->getRealInventory()->getItem(0)->equalsExact($unknown),
	'Unsupported inventory data refuses a transfer without mutating either cell');

// Only the half in the swept path is moved. Neither inventory changes ownership.
$world = pistonContainerWorld($sticky);
$left = new Chest($world, new Vector3(1, 64, 0));
$right = new Chest($world, new Vector3(1, 64, 1));
$world->blocks['1:64:0'] = $world->blocks['1:64:1'] = VanillaBlocks::CHEST()->setFacing(Facing::WEST);
$world->tileChunks['0:0']->addTile($left);
$world->tileChunks['0:0']->addTile($right);
$left->getRealInventory()->setContents($rearItems);
$right->getRealInventory()->setContents($frontItems);
checkPistonBlocks($left->pairWith($right), 'The double chest is ready');
powerPiston($world);
$world->advance();
$world->advance();
$moved = $world->getTileAt(2, 64, 0);
checkPistonBlocks($moved instanceof Chest && !$moved->isPaired() && $world->getTileAt(1, 64, 1) === $right
	&& !$right->isPaired() && $world->getTileAt(1, 64, 0) === null && $world->drops === [], 'Moving a single half detaches both pair references');
checkPistonInventory($moved, $rearItems);
checkPistonInventory($right, $frontItems);

$world = pistonContainerWorld($base);
$left = new Chest($world, new Vector3(1, 64, 0));
$right = new Chest($world, new Vector3(2, 64, 0));
$world->blocks['1:64:0'] = $world->blocks['2:64:0'] = VanillaBlocks::CHEST()->setFacing(Facing::NORTH);
$world->tileChunks['0:0']->addTile($left);
$world->tileChunks['0:0']->addTile($right);
$left->getRealInventory()->setContents($rearItems);
$right->getRealInventory()->setContents($frontItems);
checkPistonBlocks($left->pairWith($right), 'Longitudinal double chest is ready');
powerPiston($world);
$world->advance();
$world->advance();
foreach ([2 => $rearItems, 3 => $frontItems] as $at => $expected) {
	$part = $world->getTileAt($at, 64, 0);
	checkPistonBlocks($part instanceof Chest && !$part->isPaired() && $part->getInventory()->getSize() === 27
		&& $part->getSpawnCompound()->getTag(Chest::TAG_PAIRX) === null, 'Both halves become independent after a longitudinal stroke');
	checkPistonInventory($part, $expected);
}

echo "OK   split chest keeps both inventories, unsupported cargo rejected\n";
echo "OK   container listeners, stale inventory, rollback and single drop after external destruction\n";
echo "OK   piston container relocation, chest round trip, inventory isolation and unsafe tile refusal\n";
echo "OK   piston displacement on six faces, wall clipping, slime impulse isolation, honey riders, fences and spectators\n";
echo "OK   piston registration, states, delayed movement, sound events, ownership, collisions, player sync and transaction validation\n";
