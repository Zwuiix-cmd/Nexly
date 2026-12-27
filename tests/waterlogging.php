<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Blocks\Components\BlockComponentIds;
use Nexly\Blocks\Components\LiquidDetectionComponent;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Components\Types\LiquidRule;
use Nexly\Blocks\Components\Types\LiquidTouchAction;
use Nexly\Blocks\NexlyBlocks;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Blocks\Traits\PlacementProperty;
use Nexly\Blocks\Vanilla\NexlyWaterCampfire;
use Nexly\Blocks\Vanilla\NexlyWaterSoulCampfire;
use Nexly\Blocks\Vanilla\NexlyWoodenSlab;
use Nexly\Blocks\Vanilla\WaterCompatibility;
use Nexly\Blocks\Vanilla\WaterFlow;
use Nexly\Blocks\Vanilla\WaterLayer;
use Nexly\Helpers\MolangHelper;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\block\Air;
use pocketmine\block\Block;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Liquid;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\tile\Tile;
use pocketmine\block\utils\SlabType;
use pocketmine\block\utils\WoodType;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\Water;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\data\bedrock\block\BlockStateStringValues as StateValues;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\Location;
use pocketmine\event\entity\EntityExtinguishEvent;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\VanillaEnchantments;
use pocketmine\item\VanillaItems;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\UpdateBlockPacket;
use pocketmine\network\mcpe\protocol\types\entity\EntityIds;
use pocketmine\network\mcpe\serializer\ChunkSerializer;
use pocketmine\player\Player;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\io\FastChunkSerializer;
use pocketmine\world\format\LightArray;
use pocketmine\world\format\PalettedBlockArray;
use pocketmine\world\format\SubChunk;
use pocketmine\world\Position;
use pocketmine\world\World;

final class WaterloggingTestWorld extends World
{
	public const CHUNK_X = -2;
	public const CHUNK_Z = 2;

	public array $packets = [];
	public bool $locked = false;
	public array $drops = [];

	public function __construct(public readonly Chunk $chunk) {}

	public function dropItem(Vector3 $source, \pocketmine\item\Item $item, ?Vector3 $motion = null, int $delay = 10) : ?\pocketmine\entity\object\ItemEntity
	{
		if (!$item->isNull()) {
			$this->drops[] = clone $item;
		}
		return null;
	}

	public function isLoaded() : bool { return true; }

	public function isChunkLoaded(int $x, int $z) : bool
	{
		return $x === self::CHUNK_X && $z === self::CHUNK_Z;
	}

	public function getChunk(int $chunkX, int $chunkZ) : ?Chunk
	{
		return $this->isChunkLoaded($chunkX, $chunkZ) ? $this->chunk : null;
	}

	public function getOrLoadChunkAtPosition(Vector3 $pos) : ?Chunk
	{
		return $this->getChunk($pos->getFloorX() >> Chunk::COORD_BIT_SIZE, $pos->getFloorZ() >> Chunk::COORD_BIT_SIZE);
	}

	public function getTile(Vector3 $pos) : ?Tile { return null; }

	public function getBlockAt(int $x, int $y, int $z, bool $cached = true, bool $addToCache = true) : Block
	{
		$chunk = $this->getChunk($x >> Chunk::COORD_BIT_SIZE, $z >> Chunk::COORD_BIT_SIZE);
		$block = $chunk !== null && $this->isInWorld($x, $y, $z)
			? RuntimeBlockStateRegistry::getInstance()->fromStateId($chunk->getBlockStateId($x & Chunk::COORD_MASK, $y, $z & Chunk::COORD_MASK))
			: VanillaBlocks::AIR();
		$block->position($this, $x, $y, $z);
		return $block;
	}

	// These tests advance the relevant fluid cells explicitly.
	public function notifyNeighbourBlockUpdate(Vector3 $pos) : void {}

	public function setBlockAt(int $x, int $y, int $z, Block $block, bool $update = true) : void
	{
		$block = clone $block;
		$block->position($this, $x, $y, $z);
		$block->writeStateToWorld();
	}

	public function isChunkLocked(int $chunkX, int $chunkZ) : bool { return $this->locked; }

	public function isInWorld(int $x, int $y, int $z) : bool { return $y >= -64 && $y < 320; }

	public function getChunkListeners(int $chunkX, int $chunkZ) : array { return []; }

	public function broadcastPacketToViewers(Vector3 $pos, ClientboundPacket $packet) : void
	{
		$this->packets[] = [$pos, $packet];
	}
}

final class WaterloggingTestEntity extends Entity
{
	public array $extinguishCauses = [];

	public function __construct(Position $block)
	{
		$x = $block->x + 0.5;
		$y = $block->y + 0.75;
		$z = $block->z + 0.5;
		$this->location = new Location($x, $y, $z, $block->getWorld(), 0, 0);
		$this->boundingBox = new AxisAlignedBB($x - 0.25, $y, $z - 0.25, $x + 0.25, $y + 1, $z + 0.25);
		$this->fallDistance = 6.0;
		$this->fireTicks = 40;
	}

	public function __destruct() {}
	public static function getNetworkTypeId() : string { return EntityIds::PIG; }
	protected function getInitialSizeInfo() : EntitySizeInfo { return new EntitySizeInfo(1, 0.5); }
	protected function getInitialDragMultiplier() : float { return 0.0; }
	protected function getInitialGravity() : float { return 0.0; }

	public function extinguish(int $cause = EntityExtinguishEvent::CAUSE_CUSTOM) : void
	{
		$this->extinguishCauses[] = $cause;
		parent::extinguish($cause);
	}
}


function checkLogging(bool $condition, string $message) : void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function checkLiquidPacket(WaterloggingTestWorld $world, Position $position, int $stateId) : void
{
	$packets = array_values(array_filter($world->packets, static fn (array $sent) =>
		$sent[1] instanceof UpdateBlockPacket && $sent[1]->dataLayerId === UpdateBlockPacket::DATA_LAYER_LIQUID));
	checkLogging(count($packets) === 1, 'Expected one liquid-layer block update');
	[$viewersAt, $packet] = $packets[0];
	checkLogging($viewersAt->getFloorX() === $position->getFloorX() && $viewersAt->getFloorY() === $position->getFloorY()
		&& $viewersAt->getFloorZ() === $position->getFloorZ(), 'Liquid update went to viewers of the wrong cell');
	checkLogging($packet->blockPosition->getX() === $position->getFloorX()
		&& $packet->blockPosition->getY() === $position->getFloorY()
		&& $packet->blockPosition->getZ() === $position->getFloorZ(), 'Liquid update used the wrong coordinates');
	$translator = TypeConverter::getInstance()->getBlockTranslator();
	checkLogging($packet->blockRuntimeId === $translator->internalIdToNetworkId($stateId), 'Incorrect network state in liquid-layer update');
}

$airId = VanillaBlocks::AIR()->getStateId();
$slabId = VanillaBlocks::OAK_SLAB()->getStateId();
$stoneId = VanillaBlocks::STONE()->getStateId();
$water = VanillaBlocks::WATER();
$waterId = $water->getStateId();

$localX = 15;
$localY = 15;
$localZ = 2;
$primary = new PalettedBlockArray($airId);
$primary->set($localX, $localY, $localZ, $slabId);
$primary->set($localX - 1, $localY, $localZ, $stoneId);
$biomes = new PalettedBlockArray(1);
$biomes->set($localX, $localY, $localZ, 4);
$skyLight = LightArray::fill(11);
$blockLight = LightArray::fill(5);
$subChunk = new SubChunk($airId, [$primary], $biomes, $skyLight, $blockLight);
$chunk = new Chunk([-1 => $subChunk], true);
$chunk->getSubChunk(0)->setBlockStateId(0, 0, 0, $stoneId);
$chunk->clearTerrainDirtyFlags();

$world = new WaterloggingTestWorld($chunk);
$position = new Position(-17, -1, 34, $world);
$adjacent = new Position(-18, -1, 34, $world);
$unloaded = new Position(0, -1, 34, $world);
$outOfBounds = new Position(-17, -65, 34, $world);
checkLogging(WaterLayer::get($position) === null, 'A dry cell already reads as waterlogged');
checkLogging(WaterLayer::get($unloaded) === null && !WaterLayer::set($unloaded, $water), 'Accessing an unloaded chunk should fail');
checkLogging(WaterLayer::get($outOfBounds) === null && !WaterLayer::set($outOfBounds, $water), 'Accessing an out-of-world cell should fail');
$world->locked = true;
checkLogging(!WaterLayer::set($position, $water), 'A locked chunk was modified');
checkLogging(WaterLayer::get($position) === null && $world->packets === [], 'Rejected writes changed the liquid layer or sent a packet');
$world->locked = false;

checkLogging(WaterLayer::set($position, $water), 'Cannot waterlog an existing primary-layer block');
checkLogging($chunk->getTerrainDirtyFlag(Chunk::DIRTY_FLAG_BLOCKS), 'Waterlogging did not mark block data dirty');
$stored = WaterLayer::get($position);
checkLogging($stored instanceof Water && $stored->getStateId() === $waterId, 'The secondary layer did not yield the source water state');
checkLiquidPacket($world, $position, $waterId);

$current = $chunk->getSubChunk(-1);
$layers = $current->getBlockLayers();
checkLogging(count($layers) === 2, 'The secondary layer was not allocated');
checkLogging($layers[0]->get($localX, $localY, $localZ) === $slabId, 'Waterlogging replaced the primary block');
checkLogging($layers[0]->get($localX - 1, $localY, $localZ) === $stoneId, 'Waterlogging replaced an adjacent primary block');
checkLogging($layers[1]->get($localX, $localY, $localZ) === $waterId, 'Water was stored in the wrong layer or cell');
checkLogging($layers[1]->get($localX - 1, $localY, $localZ) === $airId, 'Water leaked into the adjacent secondary block');
checkLogging($chunk->getSubChunk(0)->getBlockStateId(0, 0, 0) === $stoneId, 'An adjacent subchunk was replaced');
checkLogging($current->getBiomeArray()->get($localX, $localY, $localZ) === 4
	&& $current->getBiomeArray()->get($localX - 1, $localY, $localZ) === 1, 'Waterlogging changed the biome palette');
checkLogging($current->getBlockSkyLightArray()->isUniform(11) && $current->getBlockLightArray()->isUniform(5), 'Waterlogging reset the light arrays');

$world->packets = [];
checkLogging(WaterLayer::set($adjacent, $water), 'Cannot modify an already allocated secondary layer');
checkLiquidPacket($world, $adjacent, $waterId);

$restored = FastChunkSerializer::deserializeTerrain(FastChunkSerializer::serializeTerrain($chunk))->getSubChunk(-1);
$restoredLayers = $restored->getBlockLayers();
checkLogging(count($restoredLayers) === 2, 'The chunk serializer lost the second layer');
checkLogging($restoredLayers[0]->get($localX, $localY, $localZ) === $slabId
	&& $restoredLayers[0]->get($localX - 1, $localY, $localZ) === $stoneId, 'Serialization changed the primary palette');
checkLogging($restoredLayers[1]->get($localX, $localY, $localZ) === $waterId
	&& $restoredLayers[1]->get($localX - 1, $localY, $localZ) === $waterId, 'Serialization changed the secondary palette');
checkLogging($restored->getBiomeArray()->get($localX, $localY, $localZ) === 4, 'Serialization lost the biome palette');
$wire = new ByteBufferWriter();
ChunkSerializer::serializeSubChunk($restored, TypeConverter::getInstance()->getBlockTranslator(), $wire, false);
checkLogging(substr($wire->getData(), 0, 2) === "\x08\x02", 'The network subchunk omitted a storage layer');

$world->packets = [];
$chunk->clearTerrainDirtyFlags();
checkLogging(WaterLayer::set($position, null), 'Cannot remove water from the secondary layer');
checkLogging($chunk->getTerrainDirtyFlag(Chunk::DIRTY_FLAG_BLOCKS), 'Removing water did not mark block data dirty');
checkLogging(WaterLayer::get($position) === null && WaterLayer::get($adjacent)?->getStateId() === $waterId,
	'Removing water also changed an adjacent cell');
checkLiquidPacket($world, $position, $airId);
$current = $chunk->getSubChunk(-1);
checkLogging($current->getBlockStateId($localX, $localY, $localZ) === $slabId, 'Removing water replaced the primary block');
checkLogging($current->getBiomeArray()->get($localX, $localY, $localZ) === 4
	&& $current->getBlockSkyLightArray()->isUniform(11) && $current->getBlockLightArray()->isUniform(5),
	'Removing water changed the biome or light arrays');

$flowFaces = [
	'down' => Facing::DOWN, 'up' => Facing::UP, 'north' => Facing::NORTH,
	'south' => Facing::SOUTH, 'west' => Facing::WEST, 'east' => Facing::EAST,
];
checkLogging(Face::ALL === array_keys($flowFaces), 'Unexpected Bedrock face ordering');
foreach (array_keys($flowFaces) as $index => $direction) {
	$mask = (new LiquidRule(true, stopsLiquidFlowingFromDirection: [$direction]))->toNBT()->getTag('stopsLiquidFromDirection');
	checkLogging($mask instanceof ByteTag && $mask->getValue() === (1 << $index), "Incorrect Bedrock water-flow bit for $direction");
}
$mask = (new LiquidRule(true, stopsLiquidFlowingFromDirection: array_reverse(Face::ALL)))->toNBT()->getByte('stopsLiquidFromDirection');
checkLogging($mask === 0b111111, 'Combining all directions did not set all six Bedrock water-flow bits');
$mask = (new LiquidRule(true, stopsLiquidFlowingFromDirection: ['east', 'up', 'east', 'up']))->toNBT()->getByte('stopsLiquidFromDirection');
checkLogging($mask === ((1 << 5) | (1 << 1)), 'Duplicate directions changed the Bedrock water-flow bits');
foreach (['unknown', 'side', 'UP', 1, true, null, ['up']] as $invalidDirection) {
	try {
		new LiquidRule(true, stopsLiquidFlowingFromDirection: ['east', $invalidDirection]);
	} catch (InvalidArgumentException) {
		continue;
	}
	throw new RuntimeException('Invalid direction was accepted: ' . var_export($invalidDirection, true));
}

$makeSlab = static fn (int $id) => new NexlyWoodenSlab(
	new BlockIdentifier($id), 'Test slab', new BlockTypeInfo(VanillaBlocks::OAK_SLAB()->getBreakInfo()), WoodType::OAK
);
$componentId = BlockComponentIds::LIQUID_DETECTION;
$slabs = [];
foreach (['default' => null, 'custom_wet' => true, 'custom_dry' => false] as $family => $canContain) {
	$id = "nexlytest:water_slab_$family";
	$builder = NexlyBlocks::buildComplex($id, $makeSlab);
	$custom = null;
	if ($canContain !== null) {
		$custom = new LiquidDetectionComponent([
			new LiquidRule($canContain, onLiquidTouches: LiquidTouchAction::NO_REACTION)
		]);
		$builder->addComponent($custom);
	}
	$builder->register(creative: false);
	$slabs[$family] = $builder->paletteBlock($id);
	$base = $builder->getComponent($componentId);
	$rule = $base->toNBT()->getListTag('detectionRules')->get(0);
	checkLogging($rule->getByte('canContainLiquid') === (int) ($canContain ?? true), "Wrong base water component for $family slabs");
	checkLogging($rule->getString('onLiquidTouches') === ($custom === null ? LiquidTouchAction::BLOCKING : LiquidTouchAction::NO_REACTION),
		"Wrong water contact behavior for $family slabs");
	checkLogging($custom === null || $base === $custom, "The explicit water component was replaced for $family slabs");
	foreach ($flowFaces as $direction => $face) {
		checkLogging(WaterCompatibility::acceptsFlow($slabs[$family], $face) === ($family === 'custom_wet'),
			"Wrong incoming water result for $family slabs on side $direction");
	}
	$doubleCount = 0;
	foreach ($builder->getPermutations() as $permutation) {
		$isDouble = str_contains($permutation->getCondition(), MolangHelper::stateEquals(PlacementProperty::DOUBLE, true));
		$doubleCount += (int) $isDouble;
		$override = $permutation->getComponents()[$componentId] ?? null;
		if ($isDouble && $custom === null) {
			$rule = $override?->toNBT()->getListTag('detectionRules')->get(0);
			checkLogging($rule?->getByte('canContainLiquid') === 0 && $rule->getString('onLiquidTouches') === LiquidTouchAction::BLOCKING,
				'A double slab still advertises waterlogging');
		} else {
			checkLogging($override === null, "The slab permutation overwrote water detection for $family slabs");
		}
	}
	checkLogging($doubleCount === 2, "Expected two double slab permutations for $family slabs");
}

$directionalId = 'nexlytest:water_slab_directional';
$directionalSlab = NexlyBlocks::buildComplex($directionalId, $makeSlab)
	->addComponent(new LiquidDetectionComponent([
		new LiquidRule(canContainLiquid: true, onLiquidTouches: LiquidTouchAction::NO_REACTION, stopsLiquidFlowingFromDirection: ['east', 'up'])
	]))
	->register(creative: false)->paletteBlock($directionalId);
foreach ($flowFaces as $direction => $face) {
	$blocked = $direction === 'east' || $direction === 'up';
	checkLogging(WaterCompatibility::acceptsFlow($directionalSlab, $face) === !$blocked,
		"Wrong incoming water result for a directional slab on side $direction");
	checkLogging(WaterCompatibility::stopsFlow($directionalSlab, $face) === $blocked,
		"Wrong outgoing water result for a directional slab on side $direction");
}

foreach ([
	'still source' => [$water->getStillForm(), true],
	'flowing source' => [$water->getFlowingForm(), true],
	'still decayed water' => [(clone $water)->setStill()->setDecay(1), false],
	'flowing decayed water' => [(clone $water)->setStill(false)->setDecay(1), false],
	'falling water' => [(clone $water)->setFalling(true), false],
] as $case => [$before, $source]) {
	$chunk->setBlockStateId($localX, -2, $localZ, $before->getStateId());
	$target = new Position(-17, -2, 34, $world);
	$world->setBlock($target, $slabs['default']);
	checkLogging($chunk->getBlockStateId($localX, -2, $localZ) === $slabs['default']->getStateId(), "Placement failed over $case");
	checkLogging(WaterLayer::get($target)?->getStateId() === ($source ? $before->getStateId() : null),
		"Incorrect secondary water state after placement over $case");
	if ($source) {
		WaterLayer::set($target, null);
	}
}

foreach ($slabs as $family => $slab) {
	$chunk->setBlockStateId($localX, -2, $localZ, $waterId);
	$double = (clone $slab)->setSlabType(SlabType::DOUBLE);
	$world->setBlock($target, $double);
	checkLogging($chunk->getBlockStateId($localX, -2, $localZ) === $double->getStateId(), "Could not place double slab for $family");
	checkLogging(WaterLayer::get($target)?->getStateId() === ($family === 'custom_wet' ? $waterId : null),
		"Unexpected double slab water state for $family");
	if ($family === 'custom_wet') {
		WaterLayer::set($target, null);
	}
}

$world->setBlock($target, $slabs['default']);
checkLogging(WaterLayer::set($target, $water), 'Could not waterlog a single slab before merging');
$world->packets = [];
$world->setBlock($target, (clone $slabs['default'])->setSlabType(SlabType::DOUBLE));
checkLogging(WaterLayer::get($target) === null, 'Merging two slabs retained their existing secondary water');
checkLiquidPacket($world, $target, $airId);

echo "OK   waterlogged block storage, isolation, chunk serialization, liquid-layer updates and slab water rules\n";

$slab = clone $slabs['default'];
$slab->position($world, -17, -2, 34);
$world->setBlock($target, $slab);
foreach (['dry' => false, 'waterlogged' => true, 'drained' => false] as $state => $wet) {
	if ($wet) {
		checkLogging(WaterLayer::set($target, $water), 'Failed to fill the collision test cell');
	} elseif ($state === 'drained') {
		checkLogging(WaterLayer::set($target, null), 'Failed to empty the collision test cell');
	}

	$entity = new WaterloggingTestEntity($target);
	checkLogging($slab->hasEntityCollision() === $wet, "Incorrect entity collision hook on the $state slab");
	$slab->onEntityInside($entity);
	checkLogging($entity->fallDistance === ($wet ? 0.0 : 6.0), "Incorrect fall distance on the $state slab");
	checkLogging($entity->extinguishCauses === ($wet ? [EntityExtinguishEvent::CAUSE_WATER] : []),
		"Incorrect extinguish cause on the $state slab");
	checkLogging($entity->isOnFire() !== $wet, "Incorrect fire state on the $state slab");
}

$player = new class extends Player {
	public function __construct() {}
	public function __destruct() {}
};
foreach ([
	[NexlyWaterCampfire::class, VanillaBlocks::CAMPFIRE()],
	[NexlyWaterSoulCampfire::class, VanillaBlocks::SOUL_CAMPFIRE()],
] as [$class, $prototype]) {
	$campfire = new $class($prototype->getIdInfo(), $prototype->getName(), new BlockTypeInfo($prototype->getBreakInfo()));
	$campfire->setLit(false);
	$campfire->position($world, -17, -2, 34);
	// Populate the primary cell directly so the test needs no campfire block entity.
	$chunk->setBlockStateId($localX, -2, $localZ, $campfire->getStateId());
	checkLogging(WaterLayer::set($target, $water), "Failed to fill the $class test cell");
	$sword = VanillaItems::DIAMOND_SWORD()->setDamage(7);
	$sword->addEnchantment(new EnchantmentInstance(VanillaEnchantments::FIRE_ASPECT(), 1));
	foreach ([
		VanillaItems::FIRE_CHARGE()->setCount(3),
		VanillaItems::FLINT_AND_STEEL()->setDamage(7),
		$sword,
	] as $item) {
		$before = clone $item;
		$returnedItems = [];
		$handled = $campfire->onInteract($item, Facing::UP, new Vector3(0.5, 0.5, 0.5), $player, $returnedItems);
		checkLogging(!$handled, "$class consumed the interaction of {$item->getName()}");
		checkLogging($item->equalsExact($before) && $returnedItems === [], "$class consumed or damaged {$item->getName()}");
		checkLogging(!$campfire->isLit() && $chunk->getBlockStateId($localX, -2, $localZ) === $campfire->getStateId(),
			"$class lit underwater with {$item->getName()}");
		checkLogging(WaterLayer::get($target)?->getStateId() === $waterId, "$class lost its water after an ignition attempt");
	}
	checkLogging(WaterLayer::set($target, null), "Failed to empty the $class test cell");
}

echo "OK   waterlogged entity collision, extinguish cause and campfire ignition guards\n";


$channel = new WaterloggingTestWorld(new Chunk([], true));
$sourcePosition = new Position(-24, -2, 36, $channel);
$firstPosition = $sourcePosition->east();
$secondPosition = $sourcePosition->east(2);
$stone = VanillaBlocks::STONE();
for ($x = -25; $x <= -21; ++$x) {
	$channel->setBlockAt($x, -3, 36, $stone);
	$channel->setBlockAt($x, -2, 35, $stone);
	$channel->setBlockAt($x, -2, 37, $stone);
}
$channel->setBlockAt(-25, -2, 36, $stone);
$channel->setBlockAt(-21, -2, 36, $stone);
$channel->setBlock($sourcePosition, $slabs['custom_wet']);
checkLogging($channel->getBlock($firstPosition) instanceof Air && $channel->getBlock($secondPosition) instanceof Air,
	'The flow channel should start dry');
checkLogging(WaterLayer::set($sourcePosition, $water), 'Could not fill the channel source slab');

WaterFlow::tick($channel->getBlock($sourcePosition));
$first = $channel->getBlock($firstPosition);
checkLogging($first instanceof Water && !$first->isFalling() && $first->getDecay() === 1,
	'The waterlogged slab did not emit horizontal flowing water');
checkLogging(WaterFlow::touchesLayer($first), 'The flowing water did not recognise the adjacent secondary source');
checkLogging($channel->getBlock($secondPosition) instanceof Air, 'The outlet unexpectedly spread two blocks in one tick');
WaterFlow::tick($first);
$second = $channel->getBlock($secondPosition);
checkLogging($second instanceof Water && !$second->isFalling() && $second->getDecay() === 2,
	'Flow did not attenuate along the second dry cell');
checkLogging(!WaterFlow::touchesLayer($second), 'A non-adjacent flow cell reported direct secondary-layer contact');

checkLogging(WaterLayer::set($sourcePosition, null), 'Could not drain the channel source slab');
for ($tick = 0; $tick <= Liquid::MAX_DECAY; ++$tick) {
	WaterFlow::tick($channel->getBlock($sourcePosition));
	WaterFlow::tick($channel->getBlock($firstPosition));
	WaterFlow::tick($channel->getBlock($secondPosition));
}
checkLogging($channel->getBlock($firstPosition) instanceof Air && $channel->getBlock($secondPosition) instanceof Air,
	'The water current did not disappear after draining its source');
checkLogging(WaterLayer::get($sourcePosition) === null, 'The drained slab retained backflow in its secondary layer');
checkLogging($channel->getBlock($sourcePosition)->isSameState($slabs['custom_wet']), 'The current replaced the primary slab');

$channel->setBlock($sourcePosition, $directionalSlab);
checkLogging(WaterLayer::set($sourcePosition, $water), 'Could not fill the directional slab');
WaterFlow::tick($channel->getBlock($sourcePosition));
checkLogging($channel->getBlock($firstPosition) instanceof Air, 'Water escaped through the closed east face');
$channel->setBlock($firstPosition, $water);
$nextSource = $channel->getBlock($firstPosition);
checkLogging($nextSource instanceof Water && !WaterFlow::touchesLayer($nextSource),
	'A water source recognised a secondary layer through its closed entry face');

// Only the first water rule counts, even when a later rule allows flow.
$duplicateId = 'nexlytest:water_slab_duplicate_rules';
$duplicate = NexlyBlocks::buildComplex($duplicateId, $makeSlab)
	->addComponent(new LiquidDetectionComponent([
		new LiquidRule(false),
		new LiquidRule(true, onLiquidTouches: LiquidTouchAction::NO_REACTION),
	]))->register(creative: false)->paletteBlock($duplicateId);
checkLogging(!WaterCompatibility::allowsWater($duplicate->getTypeId()) && !WaterCompatibility::canContain($duplicate)
	&& !WaterCompatibility::allowsFlow($duplicate), 'A later rule replaced the first rule for water');

// A user-defined double slab rule must follow the generated dry default.
$wetId = 'nexlytest:water_slab_double_only';
$wet = NexlyBlocks::buildComplex($wetId, $makeSlab)
	->addPermutation(Permutation::create(MolangHelper::stateEquals(PlacementProperty::DOUBLE, true))
		->addComponent(new LiquidDetectionComponent([new LiquidRule(true, onLiquidTouches: LiquidTouchAction::NO_REACTION)])))
	->register(creative: false)->paletteBlock($wetId);
$wetDouble = (clone $wet)->setSlabType(SlabType::DOUBLE);
checkLogging(WaterCompatibility::canContain($wetDouble) && WaterCompatibility::allowsFlow($wetDouble)
	&& !WaterCompatibility::allowsFlow($wet), 'Generated slab default hid the explicit double slab rule');

// The extinguished state cannot retain water. Do not lose a bucket while trying to extinguish this campfire.
$fireId = 'nexlytest:water_lit_only';
$fire = NexlyBlocks::buildComplex($fireId, static fn (int $id) => new NexlyWaterCampfire(
	new BlockIdentifier($id), 'Test fire', new BlockTypeInfo(VanillaBlocks::CAMPFIRE()->getBreakInfo())
))->addComponent(new LiquidDetectionComponent([new LiquidRule(true, onLiquidTouches: LiquidTouchAction::NO_REACTION)]))
	->addPermutation(Permutation::create(MolangHelper::stateEquals(StateNames::EXTINGUISHED, true))
		->addComponent(new LiquidDetectionComponent([new LiquidRule(false)])))
	->register(creative: false)->paletteBlock($fireId)->setLit(true);
$fire->position($world, -17, -2, 34);
$chunk->setBlockStateId($localX, -2, $localZ, $fire->getStateId());
$full = VanillaItems::WATER_BUCKET();
$returned = [];
checkLogging(!WaterCompatibility::acceptsFlow($fire, Facing::WEST), 'Wet fire would lose its flowing water');
checkLogging(!$fire->onInteract($full, Facing::UP, new Vector3(0.5, 0.5, 0.5), $player, $returned)
	&& $full->equalsExact(VanillaItems::WATER_BUCKET()) && $returned === [] && WaterLayer::get($target) === null
	&& $world->getBlock($target)->isSameState($fire), 'The refused campfire bucket changed items or the cell');
echo "OK   liquid rule priority, double slab override and denied campfire bucket\n";

$permutedId = 'nexlytest:water_slab_permuted';
$single = MolangHelper::stateEquals(PlacementProperty::DOUBLE, false);
$permutedSlab = NexlyBlocks::buildComplex($permutedId, $makeSlab)
	->addComponent(new LiquidDetectionComponent([new LiquidRule(canContainLiquid: false)]))
	->addPermutation(Permutation::create($single)->addComponent(new LiquidDetectionComponent([new LiquidRule(canContainLiquid: true)])))
	->addPermutation(Permutation::create(MolangHelper::and(
		MolangHelper::stateEquals(StateNames::MC_VERTICAL_HALF, StateValues::MC_VERTICAL_HALF_BOTTOM),
		$single
	))->addComponent(new LiquidDetectionComponent([
		new LiquidRule(canContainLiquid: true, onLiquidTouches: LiquidTouchAction::NO_REACTION, stopsLiquidFlowingFromDirection: ['east', 'up'])
	])))
	->register(creative: false)->paletteBlock($permutedId);
$bottom = (clone $permutedSlab)->setSlabType(SlabType::BOTTOM);
$top = (clone $permutedSlab)->setSlabType(SlabType::TOP);
$double = (clone $permutedSlab)->setSlabType(SlabType::DOUBLE);

// States are revisited in another order to catch results cached per type instead of per state.
foreach ([$bottom, $top, $double, $top, $bottom, $double, $bottom] as $state) {
	$isBottom = $state->getSlabType() === SlabType::BOTTOM;
	$name = $state->getSlabType()->name;
	checkLogging(WaterCompatibility::allowsFlow($state) === $isBottom, "Wrong flow permission for the $name permuted slab");
	foreach ($flowFaces as $direction => $face) {
		$closed = $isBottom && ($direction === 'east' || $direction === 'up');
		checkLogging(WaterCompatibility::acceptsFlow($state, $face) === ($isBottom && !$closed),
			"Wrong incoming water result for the $name permuted slab on side $direction");
		checkLogging(WaterCompatibility::stopsFlow($state, $face) === $closed,
			"Wrong outgoing water result for the $name permuted slab on side $direction");
	}
}

$currentId = (clone $water)->setStill(false)->setDecay(1)->getStateId();
foreach ([
	'bottom over a current' => [$currentId, $bottom, $currentId],
	'top over an absorbed current' => [null, $top, null],
	'top over a source' => [$waterId, $top, $waterId],
	'bottom over a kept source' => [null, $bottom, $waterId],
	'double over a kept source' => [null, $double, null],
	'double over a source' => [$waterId, $double, null],
] as $case => [$primaryWater, $state, $expected]) {
	if ($primaryWater !== null) {
		$chunk->setBlockStateId($localX, -2, $localZ, $primaryWater);
	}
	$world->setBlock($target, $state);
	checkLogging($chunk->getBlockStateId($localX, -2, $localZ) === $state->getStateId(), "Placement failed: $case");
	checkLogging(WaterLayer::get($target)?->getStateId() === $expected, "Wrong secondary water: $case");
}

echo "OK   outgoing water current, decay, draining and closed flow direction\n";
echo "OK   permutation-dependent slab water rules and state transitions\n";

// Double slabs keep the blocking base rule, top slabs are broken and bottom slabs are popped.
$touchId = 'nexlytest:water_slab_touch_actions';
$touchSlab = NexlyBlocks::buildComplex($touchId, $makeSlab)
	->addComponent(new LiquidDetectionComponent([new LiquidRule(false)]))
	->addPermutation(Permutation::create($single)->addComponent(new LiquidDetectionComponent([
		new LiquidRule(false, onLiquidTouches: LiquidTouchAction::BROKEN)
	])))
	->addPermutation(Permutation::create(MolangHelper::and(
		MolangHelper::stateEquals(StateNames::MC_VERTICAL_HALF, StateValues::MC_VERTICAL_HALF_BOTTOM),
		$single
	))->addComponent(new LiquidDetectionComponent([
		new LiquidRule(false, onLiquidTouches: LiquidTouchAction::POPPED)
	])))
	->register(creative: false)->paletteBlock($touchId);

foreach ([[SlabType::TOP, true, 0], [SlabType::BOTTOM, true, 1], [SlabType::DOUBLE, false, 0]] as [$type, $replaced, $dropCount]) {
	$channel = new WaterloggingTestWorld(new Chunk([], true));
	$sourcePosition = new Position(-24, -2, 36, $channel);
	$firstPosition = $sourcePosition->east();
	for ($x = -25; $x <= -21; ++$x) {
		$channel->setBlockAt($x, -3, 36, $stone);
		$channel->setBlockAt($x, -2, 35, $stone);
		$channel->setBlockAt($x, -2, 37, $stone);
	}
	$channel->setBlockAt(-25, -2, 36, $stone);
	$channel->setBlockAt(-21, -2, 36, $stone);
	$slab = (clone $touchSlab)->setSlabType($type);
	$channel->setBlock($firstPosition, $slab);
	$channel->setBlock($sourcePosition, $water);
	$source = $channel->getBlock($sourcePosition);
	checkLogging($source instanceof Water && WaterFlow::touchesLayer($source) === $replaced,
		"Wrong water contact detection for the {$type->name} slab");

	WaterFlow::tick($source);
	$first = $channel->getBlock($firstPosition);
	if ($replaced) {
		checkLogging($first instanceof Water && !$first->isFalling() && $first->getDecay() === 1,
			"The current did not replace the {$type->name} slab");
	} else {
		checkLogging($first->isSameState($slab), 'The current damaged the double slab');
	}
	checkLogging(WaterLayer::get($firstPosition) === null, "The {$type->name} slab left secondary water");
	checkLogging(count($channel->drops) === $dropCount, "Wrong drop count for the {$type->name} slab");
	checkLogging($dropCount === 0 || $channel->drops[0]->equalsExact($slab->asItem()), "Wrong drop for the {$type->name} slab");
}

echo "OK   broken, popped and blocking slabs react to flowing water per state\n";

