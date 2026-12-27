<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Blocks\BlockBuilder;
use Nexly\Blocks\Components\BlockComponentIds;
use Nexly\Blocks\Components\LiquidDetectionComponent;
use Nexly\Blocks\Components\Types\LiquidRule;
use Nexly\Blocks\Components\Types\LiquidTouchAction;
use Nexly\Blocks\Vanilla\NexlyWaterCampfire;
use Nexly\Blocks\Vanilla\NexlyWaterSoulCampfire;
use Nexly\Blocks\Vanilla\WaterCompatibility;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\block\Block;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\Water;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\serializer\ChunkSerializer;
use pocketmine\player\Player;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\io\FastChunkSerializer;
use pocketmine\world\format\PalettedBlockArray;
use pocketmine\world\format\SubChunk;
use pocketmine\world\sound\FireExtinguishSound;
use pocketmine\world\sound\Sound;
use pocketmine\world\World;

final class WaterTestWorld extends World
{
	private array $blocks = [];
	public array $sounds = [];
	public array $breaks = [];

	public function __construct() {}

	public function isLoaded() : bool { return true; }

	public function isInWorld(int $x, int $y, int $z) : bool { return true; }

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

	public function useBreakOn(Vector3 $vector, ?Item &$item = null, ?Player $player = null, bool $createParticles = false, array &$returnedItems = []) : bool
	{
		$this->breaks[] = $vector->asVector3();
		$this->setBlock($vector, VanillaBlocks::AIR());
		return true;
	}

	public function addSound(Vector3 $pos, Sound $sound, ?array $players = null) : void
	{
		$this->sounds[] = $sound;
	}
}

function checkWater(bool $ok, string $message) : void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

$componentId = BlockComponentIds::LIQUID_DETECTION;
foreach ([
	[VanillaBlocks::STONE(), LiquidTouchAction::BLOCKING],
	[VanillaBlocks::WHEAT(), LiquidTouchAction::POPPED],
	[VanillaBlocks::CAMPFIRE(), LiquidTouchAction::BLOCKING],
] as [$block, $action]) {
	$builder = BlockBuilder::create();
	WaterCompatibility::apply($builder, $block);
	$rule = $builder->getComponent($componentId)->toNBT()->getListTag('detectionRules')->get(0);
	checkWater($rule->getByte('canContainLiquid') === 0, 'Water containment should be disabled');
	checkWater($rule->getString('liquidType') === 'water', 'The rule detected a different liquid');
	checkWater($rule->getString('onLiquidTouches') === $action, 'The palette rule differs from PocketMine flow');
	checkWater($rule->getByte('stopsLiquidFromDirection') === 0, 'The rule advertised directional containment');
}
$builder = BlockBuilder::create();
WaterCompatibility::apply($builder, VanillaBlocks::WATER());
checkWater(!$builder->hasComponent($componentId), 'A liquid received a rule for solid or flowable blocks');
$explicit = new LiquidDetectionComponent([new LiquidRule(false)]);
$builder->addComponent($explicit);
WaterCompatibility::apply($builder, VanillaBlocks::WHEAT());
checkWater($builder->getComponent($componentId) === $explicit, 'An explicit rule was overwritten');

$airId = VanillaBlocks::AIR()->getStateId();
$stoneId = VanillaBlocks::STONE()->getStateId();
$waterId = VanillaBlocks::WATER()->getStateId();
$primary = new PalettedBlockArray($stoneId);
$secondary = new PalettedBlockArray($waterId);
$subChunk = new SubChunk($airId, [$primary, $secondary], new PalettedBlockArray(0));
$chunk = new Chunk([0 => $subChunk], true);
$restored = FastChunkSerializer::deserializeTerrain(FastChunkSerializer::serializeTerrain($chunk));
checkWater($restored->getSubChunk(0)->getBlockLayers()[1]->get(0, 0, 0) === $waterId, 'The chunk serializer lost the second layer');
checkWater($restored->getBlockStateId(0, 0, 0) === $stoneId, 'Ordinary chunk reads must refer to the primary layer');
$restored->setBlockStateId(0, 0, 0, $airId);
checkWater($restored->getSubChunk(0)->getBlockLayers()[1]->get(0, 0, 0) === $waterId, 'Ordinary writes modified the second layer');
$network = new ByteBufferWriter();
ChunkSerializer::serializeSubChunk($restored->getSubChunk(0), TypeConverter::getInstance()->getBlockTranslator(), $network, false);
checkWater(substr($network->getData(), 0, 2) === "\x08\x02", 'The network did not serialize both layers');

$water = new class(new BlockIdentifier(BlockTypeIds::newId()), 'Test water', new BlockTypeInfo(VanillaBlocks::WATER()->getBreakInfo())) extends Water {
	public function flowInto(Block $block) : void
	{
		$this->flowIntoBlock($block, 1, false);
	}
};
$world = new WaterTestWorld();
$world->setBlockAt(0, 0, 0, $water);
$world->setBlockAt(1, 0, 0, VanillaBlocks::STONE());
$world->setBlockAt(-1, 0, 0, VanillaBlocks::WHEAT());
$source = $world->getBlockAt(0, 0, 0);
$source->flowInto($world->getBlockAt(1, 0, 0));
$source->flowInto($world->getBlockAt(-1, 0, 0));
checkWater($world->getBlockAt(1, 0, 0)->getTypeId() === BlockTypeIds::STONE, 'Water replaced a blocking block');
checkWater($world->getBlockAt(-1, 0, 0) instanceof Water && count($world->breaks) === 1, 'Water did not use the native break path');

foreach ([
	[NexlyWaterCampfire::class, VanillaBlocks::CAMPFIRE(), VanillaBlocks::WATER()],
	[NexlyWaterCampfire::class, VanillaBlocks::CAMPFIRE(), $water],
	[NexlyWaterSoulCampfire::class, VanillaBlocks::SOUL_CAMPFIRE(), $water],
] as [$class, $prototype, $above]) {
	$world = new WaterTestWorld();
	$campfire = new $class($prototype->getIdInfo(), $prototype->getName(), new BlockTypeInfo($prototype->getBreakInfo()));
	$world->setBlockAt(0, 0, 0, $campfire->setLit(true));
	$world->setBlockAt(1, 0, 0, $above);
	$world->getBlockAt(0, 0, 0)->onNearbyBlockChange();
	checkWater($world->getBlockAt(0, 0, 0)->isLit(), 'Water beside a campfire simulated containment');
	$world->setBlockAt(0, 1, 0, $above);
	$world->getBlockAt(0, 0, 0)->onNearbyBlockChange();
	$world->getBlockAt(0, 0, 0)->onNearbyBlockChange();
	checkWater(!$world->getBlockAt(0, 0, 0)->isLit(), 'Water above the campfire did not extinguish it');
	checkWater($world->getBlockAt(0, 1, 0) instanceof Water, 'Extinguishing removed the water');
	checkWater(count($world->sounds) === 1 && $world->sounds[0] instanceof FireExtinguishSound, 'Extinguishing played an incorrect sound');
}

echo "OK   liquid detection, native flow, secondary-layer transport and campfire contact\n";

