<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Blocks\Components\ConnectionRuleComponent;
use Nexly\Blocks\Components\Types\ConnectionType;
use Nexly\Blocks\NexlyBlocks;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Blocks\Traits\BlockTrait;
use Nexly\Blocks\Traits\TraitId;
use Nexly\Blocks\Traits\TraitState;
use Nexly\Blocks\Vanilla\NativeBlockAdapter;
use Nexly\Blocks\Vanilla\TraitBlock;
use Nexly\Items\Creative\CreativeInfo;
use pocketmine\block\Block;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Opaque;
use pocketmine\block\utils\WallConnectionType;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\Wall;
use pocketmine\inventory\CreativeCategory;
use pocketmine\math\Facing;
use pocketmine\world\World;

final class ConnectionTestWorld extends World
{
	private array $blocks = [];

	public function __construct() {}

	public function isLoaded() : bool { return true; }

	public function getBlockAt(int $x, int $y, int $z, bool $cached = true, bool $addToCache = true) : Block
	{
		$block = clone ($this->blocks[$x][$y][$z] ?? VanillaBlocks::AIR());
		$block->position($this, $x, $y, $z);
		return $block;
	}

	public function setBlockAt(int $x, int $y, int $z, Block $block, bool $update = true) : void
	{
		$this->blocks[$x][$y][$z] = clone $block;
	}
}

$check = static function (bool $ok, string $message) : void {
	if (!$ok) {
		throw new RuntimeException($message);
	}
};

$register = static function (string $name, ?ConnectionRuleComponent $rule = null, array $traits = [], ?ConnectionRuleComponent $topRule = null) : Block {
	$id = 'connectiontest:' . $name;
	$builder = NexlyBlocks::buildComplex($id, static fn (int $id) : Opaque => new Opaque(
		new BlockIdentifier($id), 'Test Stone', new BlockTypeInfo(VanillaBlocks::STONE()->getBreakInfo())
	), new CreativeInfo(CreativeCategory::NATURE));
	foreach ($traits as $trait) {
		$builder->addTrait($trait);
	}
	if ($rule !== null) {
		$builder->addComponent($rule);
	}
	if ($topRule !== null) {
		$builder->addPermutation(Permutation::create("q.block_state('minecraft:vertical_half') == 'top'")->addComponent($topRule));
	}
	return $builder->register(false)->paletteBlock($id);
};

$connectionTrait = new BlockTrait(TraitId::CONNECTION, new TraitState('cardinal_connections'));
$ruled = $register('ruled', new ConnectionRuleComponent(ConnectionType::ALL, ['west']),
	[new BlockTrait(TraitId::PLACEMENT_POSITION, new TraitState('vertical_half'))], new ConnectionRuleComponent(ConnectionType::NONE));
$check($ruled instanceof TraitBlock, 'No runtime assigned to the ruled target');
$ruledTop = clone $ruled;
$ruledTop->setTraitState('minecraft:vertical_half', 'top');
$onlyFences = $register('only_fences', new ConnectionRuleComponent(ConnectionType::ONLY_FENCES));
$none = $register('none', new ConnectionRuleComponent(ConnectionType::NONE));

$oak = NativeBlockAdapter::adapt(VanillaBlocks::OAK_FENCE());
$sources = [
	'oak fence' => $oak,
	'nether brick fence' => NativeBlockAdapter::adapt(VanillaBlocks::NETHER_BRICK_FENCE()),
	'glass pane' => NativeBlockAdapter::adapt(VanillaBlocks::GLASS_PANE()),
	'wall' => NativeBlockAdapter::adapt(VanillaBlocks::COBBLESTONE_WALL()),
	'custom' => $register('source', traits: [$connectionTrait]),
	// its own rule only restricts what connects to it, never what it connects to
	'custom none' => $register('source_none', new ConnectionRuleComponent(ConnectionType::NONE, ['west']), [$connectionTrait]),
];

$update = static function (ConnectionTestWorld $world, int $y = 1) : Block {
	$world->getBlockAt(0, $y, 0)->onNearbyBlockChange();
	return $world->getBlockAt(0, $y, 0);
};
$connected = static fn (Block $block, int $face) : bool => match (true) {
	$block instanceof Wall => $block->getConnection($face) !== null,
	$block instanceof TraitBlock => $block->getTraitStates()['minecraft:connection_' . [
		Facing::NORTH => 'north', Facing::SOUTH => 'south', Facing::WEST => 'west', Facing::EAST => 'east'
	][$face]],
	default => $block->isConnectedAt($face),
};

foreach ($sources as $name => $source) {
	// [target, linked when the target is west of the source, linked when it is east]
	// An enabled direction is the target's own face: "west" accepts a source standing to its west.
	$targets = [
		'stone' => [VanillaBlocks::STONE(), true, true],
		'torch' => [VanillaBlocks::TORCH(), false, false],
		'ruled bottom' => [$ruled, false, true],
		'ruled top' => [$ruledTop, false, false],
		'only_fences' => [$onlyFences, $name === 'oak fence', $name === 'oak fence'],
		'none' => [$none, false, false],
	];
	foreach ($targets as $label => [$target, $west, $east]) {
		foreach ([[Facing::WEST, -1, $west], [Facing::EAST, 1, $east]] as [$face, $x, $expected]) {
			$world = new ConnectionTestWorld();
			$world->setBlockAt(0, 1, 0, $source);
			// Start linked to stone, then replace it, so that stale links are caught.
			$world->setBlockAt($x, 1, 0, VanillaBlocks::STONE());
			$check($connected($update($world), $face), "$name did not link to stone at x=$x");
			$world->setBlockAt($x, 1, 0, $target);
			$check($connected($update($world), $face) === $expected, "Unexpected link from $name to $label at x=$x");
			$world->setBlockAt($x, 1, 0, VanillaBlocks::AIR());
			$check(!$connected($update($world), $face), "$name kept a link to air at x=$x");
		}
	}
}
echo 'OK   incoming connection rules for ' . count($sources) . " sources\n";

$short = WallConnectionType::SHORT;
$tall = WallConnectionType::TALL;
$wall = $sources['wall'];
$stone = VanillaBlocks::STONE();
$world = new ConnectionTestWorld();
$expect = static function (string $label, array $sides, ?bool $post = null) use (&$world, $update, $check) : void {
	$block = $update($world);
	$check($block instanceof Wall, "$label: the wall disappeared");
	foreach (Facing::HORIZONTAL as $face) {
		$check($block->getConnection($face) === ($sides[$face] ?? null), "$label: unexpected side $face");
	}
	$check($post === null || $block->isPost() === $post, "$label: unexpected post");
};

$world->setBlockAt(0, 1, 0, $wall);
$expect('isolated', [], true);
$world->setBlockAt(0, 1, -1, $stone);
$world->setBlockAt(0, 1, 1, $stone);
$straight = [Facing::NORTH => $short, Facing::SOUTH => $short];
$expect('straight', $straight, false);
$world->setBlockAt(0, 2, 0, $stone);
$expect('full block above', [Facing::NORTH => $tall, Facing::SOUTH => $tall], false);
$world->setBlockAt(0, 2, 0, VanillaBlocks::TORCH());
$expect('torch above', $straight, true);
$world->setBlockAt(0, 2, 0, VanillaBlocks::AIR());
$world->setBlockAt(0, 1, 1, VanillaBlocks::AIR());
$world->setBlockAt(1, 1, 0, $stone);
$expect('corner', [Facing::NORTH => $short, Facing::EAST => $short], true);
$world->setBlockAt(0, 1, -1, VanillaBlocks::AIR());
$world->setBlockAt(1, 1, 0, VanillaBlocks::AIR());
$expect('after removal', [], true);

// Only the sides that the upper wall connects become tall below it.
$world = new ConnectionTestWorld();
$world->setBlockAt(0, 1, 0, $wall);
$world->setBlockAt(0, 2, 0, $wall);
$world->setBlockAt(0, 1, -1, $stone);
$world->setBlockAt(0, 1, 1, $stone);
$world->setBlockAt(0, 2, -1, $stone);
$update($world, 2);
$expect('stacked', [Facing::NORTH => $tall, Facing::SOUTH => $short]);
echo "OK   wall heights and posts\n";
