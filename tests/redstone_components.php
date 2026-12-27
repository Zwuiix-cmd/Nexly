<?php

/*
 * Redstone components of generic custom blocks, without a server.
 * Usage: php tests/redstone_components.php
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/fixtures/RedstoneBlock.php';

use Nexly\Blocks\Components\RedstoneConductivityBlockComponent;
use Nexly\Blocks\Components\RedstoneConsumerBlockComponent;
use Nexly\Blocks\Components\RedstoneProducerBlockComponent;
use Nexly\Blocks\Components\TransformationBlockComponent;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Blocks\Redstone\Power;
use Nexly\Blocks\Redstone\RedstoneComponents;
use Nexly\Blocks\NexlyBlocks;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Block;
use pocketmine\block\BlockBreakInfo;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Slab;
use pocketmine\block\utils\SlabType;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;

/** face name => [PocketMine face, outward vector] */
const FACES = [
	Face::DOWN => [Facing::DOWN, [0, -1, 0]],
	Face::UP => [Facing::UP, [0, 1, 0]],
	Face::NORTH => [Facing::NORTH, [0, 0, -1]],
	Face::SOUTH => [Facing::SOUTH, [0, 0, 1]],
	Face::WEST => [Facing::WEST, [-1, 0, 0]],
	Face::EAST => [Facing::EAST, [1, 0, 0]],
];

function check(bool $ok, string $message) : void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

function checkRejected(Closure $action, string $message) : void
{
	try{
		$action();
	}catch (InvalidArgumentException) {
		return;
	}
	throw new RuntimeException("$message: expected InvalidArgumentException");
}

/** @param list<int> $connected */
function checkProducer(Block $block, int $power, array $connected, ?int $strong, string $label) : void
{
	$actual = RedstoneComponents::strongFace($block);
	check($actual === $strong, "$label: strong face " . var_export($actual, true) . ', expected ' . var_export($strong, true));
	foreach (Facing::ALL as $towards) {
		$expected = in_array($towards, $connected, true);
		check(RedstoneComponents::connects($block, $towards) === $expected, "$label: wrong connection towards $towards");
		$output = Power::output($block, $towards);
		check($output === ($expected ? $power : 0), "$label: output $output towards $towards, expected " . ($expected ? $power : 0));
	}
}

/**
 * Right-handed positive quarter turns around X, then Y, then Z, as in mapper_regression.php.
 *
 * @param array{int, int, int} $v
 * @param array{int, int, int} $degrees
 */
function rotatedFace(array $v, array $degrees) : int
{
	foreach ([[1, 2], [2, 0], [0, 1]] as $axis => [$a, $b]) {
		for ($i = intdiv($degrees[$axis] + 360, 90) % 4; $i > 0; --$i) {
			[$v[$a], $v[$b]] = [-$v[$b], $v[$a]];
		}
	}
	foreach (FACES as [$facing, $vector]) {
		if ($vector === $v) {
			return $facing;
		}
	}
	throw new LogicException('Not an axis vector');
}

$turns = [0, 90, 180, -90];
$rotations = 0;
foreach ($turns as $x) {
	foreach ($turns as $y) {
		foreach ($turns as $z) {
			foreach (FACES as $face => [, $vector]) {
				$block = wireCustom("rotated_" . $rotations++,
					new RedstoneProducerBlockComponent(7, [$face], $face, transformRelative: true),
					new TransformationBlockComponent(new Vector3($x, $y, $z)));
				$expected = rotatedFace($vector, [$x, $y, $z]);
				checkProducer($block, 7, [$expected], $expected, "$face rotated [$x, $y, $z]");
			}
		}
	}
}
check($rotations === 384, "Expected 384 rotated blocks, got $rotations");

$quarter = new TransformationBlockComponent(new Vector3(90, 90, 90));
foreach (FACES as $face => [$facing]) {
	checkProducer(wireCustom("absolute_$face", new RedstoneProducerBlockComponent(9, [$face], $face), $quarter), 9, [$facing], $facing, "absolute $face");
}
checkProducer(wireCustom('defaults', new RedstoneProducerBlockComponent(15)), 15, Facing::ALL, null, 'producer defaults');
checkProducer(wireCustom('empty', new RedstoneProducerBlockComponent(15, [])), 15, [], null, 'empty connected_faces');
checkProducer(wireCustom('excluded', new RedstoneProducerBlockComponent(14, [Face::WEST], Face::EAST)), 14, [Facing::WEST], null, 'disconnected strong face');
checkProducer(wireCustom('zero', new RedstoneProducerBlockComponent(0)), 0, Facing::ALL, null, 'power 0');

checkRejected(static fn() => new RedstoneProducerBlockComponent(1, ['side']), 'invalid connected face');
checkRejected(static fn() => new RedstoneProducerBlockComponent(1, ['Up']), 'connected face with wrong case');
checkRejected(static fn() => new RedstoneProducerBlockComponent(1, [Face::UP, Face::UP]), 'duplicate connected face');
checkRejected(static fn() => new RedstoneProducerBlockComponent(1, stronglyPoweredFace: 'side'), 'invalid strongly powered face');
checkRejected(static fn() => new RedstoneProducerBlockComponent(1, stronglyPoweredFace: ''), 'empty strongly powered face');
checkRejected(static fn() => Permutation::create('true')->addComponent(new RedstoneConsumerBlockComponent()), 'consumer in a permutation');

// null = component absent. A plain custom block is an insulator that lets wire step down.
$conductivities = [null, [true, false], [false, false], [true, true], [false, true]];
$combos = 0;
foreach ($conductivities as $conductivity) {
	foreach ([null, false, true] as $propagates) {
		$components = [];
		if ($conductivity !== null) {
			$components[] = new RedstoneConductivityBlockComponent(...$conductivity);
		}
		if ($propagates !== null) {
			$components[] = new RedstoneConsumerBlockComponent(propagatesPower: $propagates);
		}
		[$stepDown, $conductor] = $conductivity ?? [true, false];
		$label = 'conductivity ' . json_encode($conductivity) . ', consumer ' . json_encode($propagates);
		$block = wireCustom("combo_" . $combos++, ...$components);
		check(RedstoneComponents::blocksWire($block) === $conductor, "$label: wrong wire cutting");
		check(RedstoneComponents::conducts($block) === ($conductor && $propagates !== false), "$label: wrong conducts()");
		check(RedstoneComponents::allowsStepDown($block) === ($stepDown || $conductor), "$label: wrong allowsStepDown()");
		check(RedstoneComponents::strongFace($block) === null, "$label: unexpected strong face");
		foreach (Facing::ALL as $towards) {
			check(Power::output($block, $towards) === 0, "$label: non producer emits towards $towards");
		}
	}
}

echo "OK   redstone components: $rotations rotated producers, 6 absolute faces, defaults, validation, $combos conductor/consumer combos\n";

// Single slabs allow upward-only propagation. Both origins of a merged slab conduct.
foreach ([false, true] as $override) {
	$id = $override ? 'nexlytest:override_slab' : 'nexlytest:circuit_slab';
	$builder = NexlyBlocks::buildComplex($id, static fn(int $id) => new Slab(
		new BlockIdentifier($id), 'Test slab', new BlockTypeInfo(BlockBreakInfo::instant())
	));
	if ($override) {
		$builder->addComponent(new RedstoneConductivityBlockComponent(true, false));
	}
	$slab = $builder->register(false, asItem: false)->paletteBlock($id);
	$count = 0;
	foreach ($slab->generateStatePermutations() as $state) {
		$double = $state->getSlabType() === SlabType::DOUBLE;
		$tag = BlockMappings::getInstance()->getStateComponent($state, 'minecraft:redstone_conductivity');
		check($tag !== null && (bool) $tag->getByte('redstoneConductor') === (!$override && $double), "$id palette conductor");
		check(RedstoneComponents::conducts($state) === (!$override && $double), "$id server conduction");
		check(RedstoneComponents::allowsStepDown($state) === ($override || $double), "$id downward dust");
		++$count;
	}
	check($count === 4, "$id missing half or merged origin");
}
echo "OK   slab conductivity, step direction and explicit override for both merged origins\n";
