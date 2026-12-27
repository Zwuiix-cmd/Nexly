<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Blocks\BlockBuilder;
use Nexly\Blocks\BlockPalette;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\RedstoneComparator;
use pocketmine\block\RedstoneRepeater;
use pocketmine\block\RedstoneWire;
use pocketmine\block\VanillaBlocks;
use pocketmine\data\bedrock\block\BlockStateNames as States;
use pocketmine\math\Facing;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\world\format\io\GlobalBlockStateHandlers;

function checkModel(bool $ok, string $message) : void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

$families = [
	'repeater' => [VanillaBlocks::REDSTONE_REPEATER(), 64, 5, [
		States::MC_CARDINAL_DIRECTION, States::POWERED_BIT, States::REPEATER_DELAY, States::LOCKED
	]],
	'comparator' => [VanillaBlocks::REDSTONE_COMPARATOR(), 16, 5, [
		States::MC_CARDINAL_DIRECTION, States::OUTPUT_LIT_BIT, States::OUTPUT_SUBTRACT_BIT
	]],
	'redstone_wire' => [VanillaBlocks::REDSTONE_WIRE(), 1296, 15, [
		States::REDSTONE_SIGNAL, States::REDSTONE_NORTH, States::REDSTONE_SOUTH, States::REDSTONE_WEST, States::REDSTONE_EAST
	]],
];
foreach ($families as $family => [$prototype, , $permutations, $properties]) {
	$id = "nexlytest:models_$family";
	$factory = static fn (int $numericId) => new $prototype(
		new BlockIdentifier($numericId, $prototype->getIdInfo()->getTileClass()),
		$prototype->getName(),
		new BlockTypeInfo($prototype->getBreakInfo(), $prototype->getTypeTags(), $prototype->getEnchantmentTags())
	);
	$builder = BlockBuilder::create()->setStringId($id)->setBlock($factory);
	$builder->register(creative: false);

	$mapping = BlockMappings::getInstance()->getMapping($id);
	$root = $mapping->getEntry()->getStates()->getRoot();
	$components = $root->getCompoundTag('components');
	$geometry = $components->getCompoundTag('minecraft:geometry');
	$asset = json_decode(file_get_contents(__DIR__ . "/../resources/pack/models/blocks/$family.geo.json"), true, flags: JSON_THROW_ON_ERROR);
	$definition = $asset['minecraft:geometry'][0];
	checkModel($geometry->getString('identifier') === $definition['description']['identifier'], "$family geometry identifier differs from the pack");
	$bones = array_column($definition['bones'], 'name');
	foreach ($geometry->getCompoundTag('bone_visibility') as $bone => $expression) {
		checkModel(in_array($bone, $bones, true), "$family references unknown bone $bone");
		checkModel($expression->getString('expression') !== '', "$family has an empty visibility condition");
	}
	checkModel($root->getListTag('permutations')->count() === $permutations, "$family emitted excess visual permutations");
	$declared = [];
	foreach ($root->getListTag('properties') as $property) {
		$declared[] = $property->getString('name');
	}
	foreach ($builder->getTraits() as $trait) {
		array_push($declared, ...$trait->getState()->getNames());
	}
	checkModel(count($declared) === count($properties) && array_diff($properties, $declared) === [], "$family state was not fully declared");
	checkModel($components->getCompoundTag('minecraft:item_visual') !== null, "$family is missing its inventory visual");
}

BlockPalette::getInstance()->apply();
$dictionary = TypeConverter::getInstance()->getBlockTranslator()->getBlockStateDictionary();
$serializer = GlobalBlockStateHandlers::getSerializer();
$deserializer = GlobalBlockStateHandlers::getDeserializer();
foreach ($families as $family => [, $count, , $properties]) {
	$id = "nexlytest:models_$family";
	$block = BlockMappings::getInstance()->getMapping($id)->getBlock();
	$item = \pocketmine\item\StringToItemParser::getInstance()->parse($id);
	checkModel($item instanceof \pocketmine\item\ItemBlock && $item->getBlock()->hasSameTypeId($block), "$family must retain its ItemBlock");
	$codec = TypeConverter::getInstance()->getItemTranslator();
	[$networkId, $meta, $runtimeId] = $codec->toNetworkId($item);
	checkModel($runtimeId !== null && $codec->fromNetworkId($networkId, $meta, $runtimeId)->equals($item), "$family item translation");
	$seen = [];
	foreach ($block->generateStatePermutations() as $state) {
		if ($state instanceof RedstoneWire) {
			checkModel($state->asItem()->getBlock()->isSameState($item->getBlock()), "Carried wire must reset signal and connections");
		}
		$data = $serializer->serializeBlock($state);
		$tags = $data->getStates();
		checkModel($data->getName() === $id && array_diff($properties, array_keys($tags)) === [] && count($tags) === count($properties),
			"$family serialized to an incomplete state");
		$network = $dictionary->lookupStateIdFromData($data);
		checkModel($network !== null && $dictionary->generateDataFromStateId($network)->equals($data), "$family has no exact network state");
		checkModel(!isset($seen[$network]), "$family collapsed two states into network state $network");
		$seen[$network] = true;
		checkModel($deserializer->deserialize($data) === $state->getStateId(), "$family did not round-trip");
		if ($state instanceof RedstoneRepeater) {
			checkModel($tags[States::REPEATER_DELAY]->getValue() === $state->getDelay() - 1, "$family encoded an incorrect delay");
			checkModel((bool) $tags[States::LOCKED]->getValue() === $state->isLocked(), "$family encoded an incorrect lock");
			checkModel((bool) $tags[States::POWERED_BIT]->getValue() === $state->isPowered(), "$family encoded an incorrect powered bit");
		} elseif ($state instanceof RedstoneComparator) {
			checkModel((bool) $tags[States::OUTPUT_SUBTRACT_BIT]->getValue() === $state->isSubtractMode(), "$family encoded an incorrect mode");
			checkModel((bool) $tags[States::OUTPUT_LIT_BIT]->getValue() === $state->isPowered(), "$family encoded an incorrect powered bit");
		} elseif ($state instanceof RedstoneWire) {
			checkModel($tags[States::REDSTONE_SIGNAL]->getValue() === $state->getOutputSignalStrength(), "$family encoded an incorrect strength");
			foreach ([
				Facing::NORTH => States::REDSTONE_NORTH, Facing::SOUTH => States::REDSTONE_SOUTH,
				Facing::WEST => States::REDSTONE_WEST, Facing::EAST => States::REDSTONE_EAST
			] as $face => $property) {
				checkModel($tags[$property]->getValue() === strtolower($state->getConnection($face)->name), "$family encoded an incorrect connection");
			}
		}
	}
	checkModel(count($seen) === $count, "$family did not cover all $count runtime states");
	echo "OK   $family ($count state round trips)\n";
}

