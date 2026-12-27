<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/fixtures/TickServer.php';

use Nexly\Blocks\BlockBuilder;
use Nexly\Blocks\BlockPalette;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Components\Types\Geometry;
use Nexly\Blocks\Redstone\Power;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Block;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\tile\Tile;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\WeightedPressurePlate;
use pocketmine\block\WoodenPressurePlate;
use pocketmine\data\bedrock\block\BlockStateNames as States;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\Location;
use pocketmine\item\ItemBlock;
use pocketmine\item\StringToItemParser;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\types\entity\EntityIds;
use pocketmine\player\Player;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\sound\Sound;
use pocketmine\world\World;

function checkPlate(bool $ok, string $message) : void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

/** name => [prototype, texture, extra constructor arguments] */
$oak = VanillaBlocks::OAK_PRESSURE_PLATE();
$darkOak = VanillaBlocks::DARK_OAK_PRESSURE_PLATE();
checkPlate($oak instanceof WoodenPressurePlate && $darkOak instanceof WoodenPressurePlate, 'Unexpected wooden prototype');
$plates = [
	'stone' => [VanillaBlocks::STONE_PRESSURE_PLATE(), 'stone', [20]],
	'polished_blackstone' => [VanillaBlocks::POLISHED_BLACKSTONE_PRESSURE_PLATE(), 'polished_blackstone', [20]],
	'oak' => [$oak, 'planks', [$oak->getWoodType(), 20]],
	'dark_oak' => [$darkOak, 'dark_oak_planks', [$darkOak->getWoodType(), 20]],
	'weighted_light' => [VanillaBlocks::WEIGHTED_PRESSURE_PLATE_LIGHT(), 'gold_block', [10, 1.0]],
	'weighted_heavy' => [VanillaBlocks::WEIGHTED_PRESSURE_PLATE_HEAVY(), 'iron_block', [10, 0.1]],
];

foreach ($plates as $name => [$prototype, $texture, $arguments]) {
	$id = "nexlytest:plate_$name";
	$factory = static fn (int $numericId) => new $prototype(
		new BlockIdentifier($numericId, $prototype->getIdInfo()->getTileClass()),
		$prototype->getName(),
		new BlockTypeInfo($prototype->getBreakInfo(), $prototype->getTypeTags(), $prototype->getEnchantmentTags()),
		...$arguments
	);
	BlockBuilder::create()->setStringId($id)->setBlock($factory)->register(creative: false);

	$components = BlockMappings::getInstance()->getMapping($id)->getEntry()->getStates()->getRoot()->getCompoundTag('components');
	foreach ([
		'material_instances' => $components->getCompoundTag('minecraft:material_instances'),
		'item_visual' => $components->getCompoundTag('minecraft:item_visual')?->getCompoundTag('materialInstancesDescription'),
	] as $component => $materials) {
		$actual = $materials?->getCompoundTag('materials')?->getCompoundTag('*')?->getString('texture', '');
		checkPlate($actual === $texture, "$name $component uses '$actual', expected '$texture'");
	}
}

BlockPalette::getInstance()->apply();
$dictionary = TypeConverter::getInstance()->getBlockTranslator()->getBlockStateDictionary();
$serializer = GlobalBlockStateHandlers::getSerializer();
$deserializer = GlobalBlockStateHandlers::getDeserializer();
$mappings = BlockMappings::getInstance();
$seen = [];
foreach ($plates as $name => [$prototype]) {
	$id = "nexlytest:plate_$name";
	$block = $mappings->getMapping($id)->getBlock();
	checkPlate($block instanceof $prototype, "$name lost its PocketMine class");
	$weighted = $prototype instanceof WeightedPressurePlate;
	$item = StringToItemParser::getInstance()->parse($id);
	checkPlate($item !== null && get_class($item) === ItemBlock::class && $item->getBlock()->hasSameTypeId($block), "$name must keep a native ItemBlock");

	$signals = [];
	foreach ($block->generateStatePermutations() as $state) {
		$data = $serializer->serializeBlock($state);
		$tags = $data->getStates();
		checkPlate($data->getName() === $id && array_keys($tags) === [States::REDSTONE_SIGNAL], "$name serialized to unexpected data");
		$signal = $tags[States::REDSTONE_SIGNAL]->getValue();
		$signals[$signal] = true;
		$label = "$name signal $signal";

		$decoded = $deserializer->deserialize($data);
		checkPlate($decoded === $state->getStateId(), "$label did not round-trip");
		$network = $dictionary->lookupStateIdFromData($data);
		checkPlate($network !== null && $dictionary->generateDataFromStateId($network)->equals($data), "$label has no exact network state");
		checkPlate(!isset($seen[$network]), "$label shares a network state ID");
		$seen[$network] = true;

		$carried = $serializer->serializeBlock($state->asItem()->getBlock())->getStates();
		checkPlate($carried[States::REDSTONE_SIGNAL]->getValue() === 0, "$label item did not reset to zero");

		$geometry = $mappings->getStateComponent($state, 'minecraft:geometry')?->getString('identifier');
		checkPlate($geometry === ($signal === 0 ? Geometry::PRESSURE_PLATE_UP : Geometry::PRESSURE_PLATE_DOWN), "$label has the wrong geometry");

		$power = $weighted || $signal === 0 ? $signal : 15;
		$producer = $mappings->getStateComponent($state, 'minecraft:redstone_producer');
		checkPlate($producer?->getInt('power') === $power, "$label redstone_producer power must be $power");
		checkPlate($producer->getString('strongly_powered_face', '') === Face::DOWN, "$label must strongly power down");
		foreach (Facing::ALL as $face) {
			checkPlate(Power::output($state, $face) === $power, "$label must output $power towards face $face");
		}
	}
	ksort($signals);
	checkPlate(array_keys($signals) === range(0, 15), "$name must have 16 runtime states, got " . count($signals));

	if (!$weighted) {
		$pressed = (clone $block)->setPressed(true);
		checkPlate($serializer->serializeBlock($pressed)->getStates()[States::REDSTONE_SIGNAL]->getValue() === 1, "$name setPressed(true) must serialize to 1");
	}
	echo "OK   $name (16 state round trips)\n";
}

final class PlateTestWorld extends World
{
	private array $blocks = [];
	public array $updates = [];
	public array $delays = [];
	public array $sounds = [];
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
		// A fresh clone each time: a state change that is not written back with setBlockAt is lost.
		$block = clone ($this->blocks["$x:$y:$z"] ?? VanillaBlocks::AIR());
		$block->position($this, $x, $y, $z);
		return $block;
	}

	public function setBlockAt(int $x, int $y, int $z, Block $block, bool $update = true) : void
	{
		$this->blocks["$x:$y:$z"] = clone $block;
	}

	public function getNearbyEntities(AxisAlignedBB $bb, ?Entity $entity = null) : array
	{
		return array_values(array_filter($this->entities, static fn (Entity $candidate) =>
			$candidate !== $entity && $bb->intersectsWith($candidate->getBoundingBox())));
	}

	public function getTile(Vector3 $pos) : ?Tile { return null; }

	public function addSound(Vector3 $pos, Sound $sound, ?array $players = null) : void
	{
		$this->sounds[] = $sound;
	}

	public function notifyNeighbourBlockUpdate(Vector3 $pos) : void
	{
		$this->updates[] = [$pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ()];
	}

	public function scheduleDelayedBlockUpdate(Vector3 $pos, int $delay) : void
	{
		$this->delays[] = $delay;
	}
}

class PlateTestEntity extends Entity
{
	public bool $alive = true;

	public function __construct(World $world, float $height = 0.0)
	{
		$position = new Vector3(0.5, 1 + $height, 0.5);
		$this->id = self::nextRuntimeId();
		$this->location = new Location($position->x, $position->y, $position->z, $world, 0, 0);
		$this->boundingBox = (new AxisAlignedBB(-0.3, 0, -0.3, 0.3, 0.9, 0.3))
			->offset($position->x, $position->y, $position->z);
	}

	public function __destruct() {}
	public function isAlive() : bool { return $this->alive; }
	public static function getNetworkTypeId() : string { return EntityIds::PIG; }
	protected function getInitialSizeInfo() : EntitySizeInfo { return new EntitySizeInfo(0.9, 0.6); }
	protected function getInitialDragMultiplier() : float { return 0.0; }
	protected function getInitialGravity() : float { return 0.0; }
}

final class PlateTestPlayer extends Player
{
	public function __construct(World $world, public bool $spectator)
	{
		$this->id = self::nextRuntimeId();
		$this->location = new Location(0.5, 1, 0.5, $world, 0, 0);
		$this->boundingBox = new AxisAlignedBB(0.2, 1, 0.2, 0.8, 2.8, 0.8);
	}

	public function __destruct() {}
	public function isAlive() : bool { return true; }
	public function isSpectator() : bool { return $this->spectator; }
}

final class PlateTestArmorStand extends PlateTestEntity
{
	public static function getNetworkTypeId() : string { return EntityIds::ARMOR_STAND; }
}

/** @return array{PlateTestWorld, Closure} the closure runs one scheduled update and checks every side effect */
function plateWorld(string $name) : array
{
	$world = new PlateTestWorld();
	$world->setBlockAt(0, 0, 0, VanillaBlocks::STONE());
	$world->setBlockAt(0, 1, 0, BlockMappings::getInstance()->getMapping("nexlytest:plate_$name")->getBlock());
	$delay = str_starts_with($name, 'weighted_') ? 10 : 20;

	$step = static function (array $entities, int $expected, string $message) use ($world, $name, $delay) : void {
		$label = "$name: $message";
		$before = Power::output($world->getBlockAt(0, 1, 0), Facing::DOWN);
		$world->entities = $entities;
		$world->updates = $world->delays = $world->sounds = [];
		$world->getServer()->tick += 20;
		$world->getBlockAt(0, 1, 0)->onScheduledUpdate();

		$actual = Power::output($world->getBlockAt(0, 1, 0), Facing::DOWN);
		checkPlate($actual === $expected, "$label: expected signal $expected, got $actual");
		checkPlate(in_array([0, 0, 0], $world->updates, true) === ($before !== $expected),
			"$label: support below must be notified only on a signal change ($before -> $expected)");
		$sounds = ($before === 0) !== ($expected === 0) ? 1 : 0;
		checkPlate(count($world->sounds) === $sounds, "$label: expected $sounds sound(s), got " . count($world->sounds));
		checkPlate($world->delays === ($expected === 0 ? [] : [$delay]),
			"$label: expected a $delay tick delay, got [" . implode(', ', $world->delays) . ']');
	};

	return [$world, $step];
}

foreach (['weighted_light' => 1, 'weighted_heavy' => 10] as $name => $perLevel) {
	[$world, $step] = plateWorld($name);
	$pool = [];
	for ($i = 0; $i < 151; ++$i) {
		$pool[] = new PlateTestEntity($world);
	}
	foreach ([...range(0, 151), ...range(150, 0)] as $count) {
		// Independent integer calculation at each threshold.
		$step(array_slice($pool, 0, $count), min(15, intdiv($count + $perLevel - 1, $perLevel)), "$count entities");
	}
	echo "OK   $name (entity count thresholds, decay, delays, support updates and sound edges)\n";
}

foreach (array_keys($plates) as $name) {
	$weighted = str_starts_with($name, 'weighted_');
	$stone = $name === 'stone' || $name === 'polished_blackstone';
	$on = $weighted ? 1 : 15;
	[$world, $step] = plateWorld($name);

	$player = new PlateTestPlayer($world, true);
	$step([$player], 0, 'spectator');
	$player->spectator = false;
	$step([$player], $on, 'player entering');
	$player->spectator = true;
	$step([$player], 0, 'player becoming a spectator');

	$dead = new PlateTestArmorStand($world);
	$dead->alive = false;
	$despawning = new PlateTestArmorStand($world);
	$despawning->flagForDespawn();
	$step([$dead, $despawning], 0, 'dead or despawning entities');

	$step([new PlateTestArmorStand($world, 0.25)], 0, 'entity at Y=0.25');
	$low = new PlateTestArmorStand($world, 0.24);
	$step([$low], $on, 'entity at Y=0.24');
	$step([$low], $on, 'entity staying on the plate');
	$step([], 0, 'release');

	$other = new PlateTestEntity($world);
	$step([$other], $stone ? 0 : $on, 'non-living entity');
	$step([], 0, 'release after non-living entity');

	$leaving = new PlateTestArmorStand($world);
	$step([$leaving], $on, 'armor stand');
	$leaving->alive = false;
	$step([$leaving], 0, 'entity dying on the plate');
	echo "OK   $name (entity filtering, activation height, release)\n";
}

// An early callback left by a previous occupant of the cell must respect the new deadline.
foreach (['stone' => 20, 'weighted_heavy' => 10] as $name => $delay) {
	[$world, $step] = plateWorld($name);
	$step([new PlateTestArmorStand($world)], $name === 'stone' ? 15 : 1, 'scheduled press');
	$world->entities = [];
	$world->delays = [];
	$world->getServer()->tick += $delay - 1;
	$held = $world->getBlockAt(0, 1, 0);
	$held->onScheduledUpdate();
	checkPlate($world->delays === [1] && $world->getBlockAt(0, 1, 0)->isSameState($held), "$name released early");
	++$world->getServer()->tick;
	$world->getBlockAt(0, 1, 0)->onScheduledUpdate();
	checkPlate(Power::output($world->getBlockAt(0, 1, 0), Facing::DOWN) === 0, "$name missed release");
	$world->setBlockAt(0, 1, 0, VanillaBlocks::STONE());
	$held->onScheduledUpdate();
	checkPlate($world->getBlockAt(0, 1, 0)->hasSameTypeId(VanillaBlocks::STONE()), "$name stale reference replaced stone");
}
echo "OK   pressure plate spectators, weighted counts 0..151 in both directions and early updates\n";

// A direct state write bypasses onPostPlace. It must still wake the support and
// a slow custom plate must not lose its deadline when circuit timers are pruned.
$prototype = VanillaBlocks::STONE_PRESSURE_PLATE();
$slow = \Nexly\Blocks\Vanilla\NativeBlockAdapter::adapt(new \pocketmine\block\StonePressurePlate(
	$prototype->getIdInfo(), 'Slow plate', new BlockTypeInfo($prototype->getBreakInfo()), 100
));
$world = new PlateTestWorld();
$world->setBlockAt(0, 0, 0, VanillaBlocks::STONE());
$world->setBlockAt(0, 1, 0, $slow->setPressed(true));
$plate = $world->getBlockAt(0, 1, 0);
$plate->onNearbyBlockChange();
$plate->onNearbyBlockChange();
checkPlate($world->updates === [[0, 0, 0]] && $world->delays === [100], 'Direct write must wake the support once');
$world->getServer()->tick += 75;
$plate->onScheduledUpdate();
checkPlate($world->delays === [100, 25] && $world->getBlockAt(0, 1, 0)->isPressed(), 'Custom plate lost its recheck deadline');
$world->getServer()->tick += 25;
$plate->onScheduledUpdate();
checkPlate(!$world->getBlockAt(0, 1, 0)->isPressed(), 'Custom plate remained pressed');
echo "OK   manual pressure plate write and 100 tick custom interval\n";
