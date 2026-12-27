<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/fixtures/RedstoneBlock.php';
require __DIR__ . '/fixtures/TickServer.php';

use Nexly\Blocks\Components\RedstoneConductivityBlockComponent;
use Nexly\Blocks\Components\RedstoneConsumerBlockComponent;
use Nexly\Blocks\Components\RedstoneProducerBlockComponent;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Redstone\NexlyRedstoneTorch;
use Nexly\Blocks\Redstone\NexlyRedstoneWire;
use Nexly\Blocks\Redstone\Power;
use Nexly\Blocks\Redstone\BlockPowerTracker;
use Nexly\Events\Impl\RedstoneUpdateEvent;
use Nexly\Events\NexlyEventManager;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\tile\Tile;
use pocketmine\block\utils\RedstoneWireConnectionType;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\World;

final class WireTestWorld extends World
{
	private array $blocks = [];
	private array $nearby = [];
	private array $scheduled = [];
	private TickServer $clock;

	public function getServer() : TickServer { return $this->clock; }

	public function __construct() { $this->clock = new TickServer(); }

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
		if ($update) {
			$this->notifyNeighbourBlockUpdate(new Vector3($x, $y, $z));
		}
	}

	public int $fizz = 0;

	public function addSound(Vector3 $pos, \pocketmine\world\sound\Sound $sound, ?array $players = null) : void
	{
		if ($sound instanceof \pocketmine\world\sound\FizzSound) {
			++$this->fizz;
		}
	}

	public function getTile(Vector3 $pos) : ?Tile { return null; }

	public function notifyNeighbourBlockUpdate(Vector3 $pos) : void
	{
		$this->nearby["$pos->x:$pos->y:$pos->z"] = $pos;
		foreach (Facing::ALL as $face) {
			$side = $pos->getSide($face);
			$this->nearby["$side->x:$side->y:$side->z"] = $side;
		}
	}

	public function scheduleDelayedBlockUpdate(Vector3 $pos, int $delay) : void
	{
		$key = "$pos->x:$pos->y:$pos->z";
		$due = $this->clock->tick + $delay;
		if (!isset($this->scheduled[$key]) || $this->scheduled[$key][0] > $due) {
			$this->scheduled[$key] = [$due, $pos];
		}
	}

	public function useBreakOn(Vector3 $vector, ?Item &$item = null, ?Player $player = null, bool $createParticles = false, array &$returnedItems = []) : bool
	{
		return $this->getBlock($vector)->onBreak($item ?? VanillaItems::AIR(), $player, $returnedItems);
	}

	public function drainNearbyUpdates() : void
	{
		$updates = 0;
		while ($this->nearby !== []) {
			$key = array_key_first($this->nearby);
			$position = $this->nearby[$key];
			unset($this->nearby[$key]);
			$this->getBlock($position)->onNearbyBlockChange();
			checkWire(++$updates < 2000, 'Neighbour updates did not settle');
		}
	}

	public function advanceTick() : void
	{
		++$this->clock->tick;
		foreach ($this->scheduled as $key => [$due, $position]) {
			if ($this->clock->tick >= $due) {
				unset($this->scheduled[$key]);
				$this->getBlock($position)->onScheduledUpdate();
			}
		}
		$this->drainNearbyUpdates();
	}
}

function checkWire(bool $ok, string $message) : void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

$vanilla = VanillaBlocks::REDSTONE_WIRE();
$wire = new NexlyRedstoneWire($vanilla->getIdInfo(), $vanilla->getName(), new BlockTypeInfo($vanilla->getBreakInfo()));
$vanilla = VanillaBlocks::REDSTONE_TORCH();
$torch = new NexlyRedstoneTorch($vanilla->getIdInfo(), $vanilla->getName(), new BlockTypeInfo($vanilla->getBreakInfo()));

$world = new WireTestWorld();
$positions = [];
for ($x = 0; $x <= 16; ++$x) {
	$positions[] = new Vector3($x, 1, 0);
}
// Close a loop through two of the wires.
$positions[] = new Vector3(1, 1, 1);
$positions[] = new Vector3(2, 1, 1);
foreach ($positions as $position) {
	$world->setBlock($position->down(), VanillaBlocks::STONE());
	$world->setBlock($position, $wire);
}
$world->setBlockAt(-1, 1, 0, VanillaBlocks::REDSTONE());
$world->drainNearbyUpdates();
for ($x = 0; $x <= 16; ++$x) {
	checkWire($world->getBlockAt($x, 1, 0)->getOutputSignalStrength() === max(0, 15 - $x), "Incorrect strength at wire $x");
}
checkWire($world->getBlockAt(1, 1, 1)->getOutputSignalStrength() === 13, 'Power did not reach around a turn');
$world->setBlockAt(-1, 1, 0, VanillaBlocks::AIR());
$world->drainNearbyUpdates();
foreach ($positions as $position) {
	checkWire($world->getBlock($position)->getOutputSignalStrength() === 0, 'A wire in the network retained power after source removal');
}

$world = new WireTestWorld();
$world->setBlockAt(0, 0, 0, VanillaBlocks::STONE());
$world->setBlockAt(1, 1, 0, VanillaBlocks::STONE());
$world->setBlockAt(0, 1, 0, $wire);
$world->setBlockAt(1, 2, 0, $wire);
$world->setBlockAt(-1, 1, 0, VanillaBlocks::REDSTONE());
$world->drainNearbyUpdates();
checkWire($world->getBlockAt(0, 1, 0)->getConnection(Facing::EAST) === RedstoneWireConnectionType::UP, 'The wire lost its upward connection');
checkWire($world->getBlockAt(1, 2, 0)->getOutputSignalStrength() === 14, 'Power did not climb the step');
$world->setBlockAt(0, 2, 0, VanillaBlocks::STONE());
$world->drainNearbyUpdates();
checkWire($world->getBlockAt(1, 2, 0)->getOutputSignalStrength() === 0, 'Power climbed a blocked step');
$world->setBlockAt(0, 2, 0, VanillaBlocks::AIR());
$world->drainNearbyUpdates();
checkWire($world->getBlockAt(1, 2, 0)->getOutputSignalStrength() === 14, 'The wire did not reconnect after clearing the step');
$world->setBlockAt(0, 0, 0, VanillaBlocks::AIR());
$world->drainNearbyUpdates();
checkWire($world->getBlockAt(0, 1, 0)->hasSameTypeId(VanillaBlocks::AIR()), 'An unsupported wire remained in place');
checkWire($world->getBlockAt(1, 2, 0)->getOutputSignalStrength() === 0, 'The upper wire stayed powered after the lower wire broke');

$world = new WireTestWorld();
$world->setBlockAt(0, 0, 0, VanillaBlocks::STONE());
$world->setBlockAt(1, 1, 0, VanillaBlocks::STONE());
$world->setBlockAt(1, 2, 0, $torch);
$world->setBlockAt(0, 1, 0, $wire);
$world->drainNearbyUpdates();
checkWire($world->getBlockAt(1, 2, 0)->isLit(), 'Unpowered support extinguished a torch');
checkWire(Power::output($world->getBlockAt(1, 2, 0), Facing::DOWN) === 0, 'The torch powered its own support');
$world->setBlockAt(-1, 1, 0, VanillaBlocks::REDSTONE());
$world->drainNearbyUpdates();
$world->advanceTick();
checkWire($world->getBlockAt(1, 2, 0)->isLit(), 'The torch inverted too early');
$world->advanceTick();
checkWire(!$world->getBlockAt(1, 2, 0)->isLit(), 'The torch ignored power on its support');
$world->setBlockAt(-1, 1, 0, VanillaBlocks::AIR());
$world->drainNearbyUpdates();
$world->advanceTick();
checkWire(!$world->getBlockAt(1, 2, 0)->isLit(), 'The torch relit too early');
$world->advanceTick();
checkWire($world->getBlockAt(1, 2, 0)->isLit(), 'The torch did not relight');
$world->setBlockAt(1, 1, 0, VanillaBlocks::AIR());
$world->drainNearbyUpdates();
checkWire($world->getBlockAt(1, 2, 0)->hasSameTypeId(VanillaBlocks::AIR()), 'An unsupported torch remained in place');

// Wall torch -> block above it -> dust above the support -> the same torch.
$clock = new WireTestWorld();
$clock->setBlockAt(0, 1, 0, VanillaBlocks::STONE());
$clock->setBlockAt(1, 2, 0, VanillaBlocks::STONE());
$clock->setBlockAt(0, 2, 0, $wire);
$wallTorch = (clone $torch)->setFacing(Facing::EAST);
$clock->setBlockAt(1, 1, 0, $wallTorch);
$clock->drainNearbyUpdates();
checkWire($clock->getBlockAt(0, 2, 0)->getOutputSignalStrength() === 15, 'Feedback input missing');
for ($i = 1; $i <= 8; ++$i) {
	$clock->advanceTick();
	$clock->advanceTick();
	checkWire(!$clock->getBlockAt(1, 1, 0)->isLit(), "Torch expected off at feedback $i");
	$clock->advanceTick();
	$clock->advanceTick();
	checkWire($clock->getBlockAt(1, 1, 0)->isLit() === ($i < 8), "Burnout mismatch at feedback $i");
}
checkWire($clock->fizz === 1, 'Expected exactly one burnout sound');
$clock->setBlockAt(1, 2, 0, VanillaBlocks::AIR());
$clock->drainNearbyUpdates();
for ($i = 0; $i < 12; ++$i) {
	$clock->advanceTick();
}
checkWire(!$clock->getBlockAt(1, 1, 0)->isLit(), 'A hot torch restarted immediately after opening the loop');

// Same coordinates, separate world. An external source switching as fast must not burn the torch.
$external = new WireTestWorld();
$external->setBlockAt(0, 1, 0, VanillaBlocks::STONE());
$external->setBlockAt(1, 1, 0, $wallTorch);
$external->setBlockAt(0, 2, 0, $wire);
for ($i = 0; $i < 10; ++$i) {
	foreach ([true, false] as $input) {
		$external->setBlockAt(-1, 2, 0, $input ? VanillaBlocks::REDSTONE() : VanillaBlocks::AIR());
		$external->drainNearbyUpdates();
		$external->advanceTick();
		$external->advanceTick();
		checkWire($external->getBlockAt(1, 1, 0)->isLit() !== $input, 'External input was misclassified as a self-clock');
	}
}
checkWire($external->fizz === 0, 'External pulses burned out a torch');
for ($i = 0; $i < 30; ++$i) {
	$clock->advanceTick();
}
$clock->notifyNeighbourBlockUpdate(new Vector3(0, 1, 0));
$clock->drainNearbyUpdates();
$clock->advanceTick();
$clock->advanceTick();
checkWire($clock->getBlockAt(1, 1, 0)->isLit(), 'Cooled torch failed to restart on an update');
echo "OK   torch self-feedback, external clock, independent worlds, sound and recovery\n";

echo "OK   wire attenuation, loop decay, step, support and delayed torch inversion\n";

/** @param array<string, Block> $blocks "x:y:z" => block */
function placeAndSettle(WireTestWorld $world, array $blocks) : void
{
	foreach ($blocks as $key => $block) {
		[$x, $y, $z] = array_map('intval', explode(':', $key));
		$world->setBlockAt($x, $y, $z, $block);
	}
	$world->drainNearbyUpdates();
}

// Custom producer east of a wire; the wire to the north distinguishes a west-side link from the default cross.
$westOn = wireCustom('west_on', new RedstoneProducerBlockComponent(8, [Face::WEST]));
$westOff = wireCustom('west_off', new RedstoneProducerBlockComponent(0, [Face::WEST]));
$eastOnly = wireCustom('east_only', new RedstoneProducerBlockComponent(15, [Face::EAST]));
$world = new WireTestWorld();
placeAndSettle($world, ['0:0:0' => VanillaBlocks::STONE(), '0:0:-1' => VanillaBlocks::STONE(), '0:1:0' => $wire, '0:1:-1' => $wire]);
$side = RedstoneWireConnectionType::SIDE;
$none = RedstoneWireConnectionType::NONE;
foreach ([
	'west 8' => [$westOn, 8, $side, $none],
	'west 0' => [$westOff, 0, $side, $none],
	'east 15' => [$eastOnly, 0, $none, $side],
	'west 8 again' => [$westOn, 8, $side, $none],
	'removed' => [VanillaBlocks::AIR(), 0, $none, $side],
] as $label => [$source, $signal, $east, $south]) {
	placeAndSettle($world, ['1:1:0' => $source]);
	$dust = $world->getBlockAt(0, 1, 0);
	checkWire($dust->getOutputSignalStrength() === $signal, "Custom source $label: wrong signal");
	checkWire($dust->getConnection(Facing::EAST) === $east && $dust->getConnection(Facing::SOUTH) === $south, "Custom source $label: wrong shape");
	checkWire($world->getBlockAt(0, 1, -1)->getOutputSignalStrength() === max(0, $signal - 1), "Custom source $label: wrong neighbour signal");
}

// Diagonal step: low wire (0,1,0), support (1,1,0), high wire (1,2,0).
$stair = static function (Block $support, ?Block $above, int $sourceX, int $sourceY, int $low, int $high, string $label) use ($wire) : void {
	$world = new WireTestWorld();
	$blocks = ['0:0:0' => VanillaBlocks::STONE(), '1:1:0' => $support, '0:1:0' => $wire, '1:2:0' => $wire];
	if ($above !== null) {
		$blocks['0:2:0'] = $above;
	}
	placeAndSettle($world, $blocks);
	foreach ([[VanillaBlocks::REDSTONE(), $low, $high], [VanillaBlocks::AIR(), 0, 0]] as [$source, $expectedLow, $expectedHigh]) {
		placeAndSettle($world, ["$sourceX:$sourceY:0" => $source]);
		checkWire($world->getBlockAt(0, 1, 0)->getOutputSignalStrength() === $expectedLow, "$label: wrong low wire");
		checkWire($world->getBlockAt(1, 2, 0)->getOutputSignalStrength() === $expectedHigh, "$label: wrong high wire");
	}
};
$noStepDown = wireCustom('no_step_down', new RedstoneConductivityBlockComponent(false, false));
foreach ([
	'insulator without step down' => [$noStepDown, 0],
	'insulator with step down' => [wireCustom('step_down', new RedstoneConductivityBlockComponent(true, false)), 14],
	'conductor without step down flag' => [wireCustom('conductor_no_flag', new RedstoneConductivityBlockComponent(false, true)), 14],
] as $label => [$support, $lowFromHigh]) {
	$stair($support, null, -1, 1, 15, 14, "$label, climbing");
	$stair($support, null, 2, 2, $lowFromHigh, 15, "$label, descending");
}

// A conductor above the low wire cuts the diagonal, even if its consumer does not relay power.
$cutter = wireCustom('cutter', new RedstoneConductivityBlockComponent(true, true), new RedstoneConsumerBlockComponent(propagatesPower: false));
$plain = wireCustom('plain');
$stair($plain, $cutter, -1, 1, 15, 0, 'Cut diagonal, climbing');
$stair($plain, $cutter, 2, 2, 0, 15, 'Cut diagonal, descending');

// Target (0,1,0) <- middle (1,1,0) <- producer (2,1,0).
$strong = wireCustom('strong_west', new RedstoneProducerBlockComponent(12, stronglyPoweredFace: Face::WEST));
$wrongFace = wireCustom('strong_east', new RedstoneProducerBlockComponent(12, stronglyPoweredFace: Face::EAST));
$conductor = wireCustom('conductor', new RedstoneConductivityBlockComponent(true, true));
foreach ([
	'conductor' => [$conductor, $strong, 12],
	'propagating consumer' => [wireCustom('relay', new RedstoneConductivityBlockComponent(true, true), new RedstoneConsumerBlockComponent(propagatesPower: true)), $strong, 12],
	'nonpropagating consumer' => [$cutter, $strong, 0],
	'insulator' => [$plain, $strong, 0],
	'wrong strong face' => [$conductor, $wrongFace, 0],
	'no strong face' => [$conductor, wireCustom('weak', new RedstoneProducerBlockComponent(12)), 0],
] as $label => [$middle, $producer, $expected]) {
	$world = new WireTestWorld();
	placeAndSettle($world, ['1:1:0' => $middle, '2:1:0' => $producer]);
	checkWire(Power::from($world->getBlockAt(0, 1, 0), Facing::EAST) === $expected, "Through $label: wrong power");
	placeAndSettle($world, ['2:1:0' => VanillaBlocks::AIR()]);
	checkWire(Power::from($world->getBlockAt(0, 1, 0), Facing::EAST) === 0, "Through $label: power remained after removal");
}
echo "OK   custom producer links, step down, diagonal cut and strong power through conductors\n";

// Compare identical coordinates in two worlds. The consumer must fire at the
// inclusive threshold, survive repeated notifications, and re-arm below it.
$monitor = wireCustom('monitor', new RedstoneConsumerBlockComponent(8));
$tracker = new BlockPowerTracker();
foreach (BlockMappings::getInstance()->getMappings() as $mapping) {
	$tracker->index($mapping, $mapping->getBlock());
}
$events = [];
NexlyEventManager::getInstance()->listen(RedstoneUpdateEvent::class, static function (RedstoneUpdateEvent $event) use (&$events, $tracker) : void {
	$events[] = $event->getPowerLevel();
	if (count($events) > 10) {
		throw new RuntimeException('Consumer recursed during its own update');
	}
	$tracker->update($event->getBlock());
});
$first = new WireTestWorld();
$second = new WireTestWorld();
foreach ([$first, $second] as $world) {
	placeAndSettle($world, ['-1:1:0' => $monitor, '0:1:0' => $westOn]);
	$tracker->update($world->getBlockAt(-1, 1, 0));
	$tracker->update($world->getBlockAt(-1, 1, 0));
}
checkWire($events === [8, 8], 'Consumer isolation, threshold or reentrant notification failed');
$tracker->refreshBoundary($first, -1, 0, unloading: true);
foreach ([$first, $second] as $world) {
	$tracker->update($world->getBlockAt(-1, 1, 0));
}
checkWire($events === [8, 8, 8], 'Chunk unload forgot the wrong consumer');
foreach ([$westOff, $westOn] as $source) {
	placeAndSettle($first, ['0:1:0' => $source]);
	$tracker->update($first->getBlockAt(-1, 1, 0));
}
checkWire($events === [8, 8, 8, 8], 'Crossing the threshold a second time did not fire');
foreach ([VanillaBlocks::AIR(), $monitor] as $replacement) {
	placeAndSettle($first, ['-1:1:0' => $replacement]);
	$tracker->update($first->getBlockAt(-1, 1, 0));
}
checkWire($events === [8, 8, 8, 8, 8], 'Consumer replacement retained the previous level');

// An emitter powers dust two cells away. Only the support notification can
// reach the dust when the source changes, flips its output or is removed.
$world = new WireTestWorld();
placeAndSettle($world, ['0:0:0' => VanillaBlocks::STONE(), '0:1:0' => $wire, '1:1:0' => $conductor]);
foreach ([[$strong, 12], [$wrongFace, 0], [$strong, 12], [VanillaBlocks::AIR(), 0]] as [$source, $expected]) {
	$world->setBlockAt(2, 1, 0, $source);
	$tracker->update($world->getBlockAt(2, 1, 0));
	$world->drainNearbyUpdates();
	checkWire($world->getBlockAt(0, 1, 0)->getOutputSignalStrength() === $expected, 'Dust stayed stale across a changed support');
}
echo "OK   consumer thresholds, reentrant events, chunk unload, independent worlds and remote dust updates\n";

// Dust above the support may forbid downward transmission. That must not
// hide an independent lower branch which climbs into the middle wire.
foreach ([$plain, $noStepDown] as $support) {
	$world = new WireTestWorld();
	placeAndSettle($world, [
		'0:1:0' => VanillaBlocks::STONE(), '0:2:0' => $wire,
		'1:0:0' => VanillaBlocks::STONE(), '1:1:0' => $wire,
		'1:2:0' => $support, '1:3:0' => $wire, '2:1:0' => VanillaBlocks::REDSTONE(),
	]);
	checkWire($world->getBlockAt(0, 2, 0)->getOutputSignalStrength() === 14, 'Upper branch masked the lower wire');
	checkWire($world->getBlockAt(1, 3, 0)->getOutputSignalStrength() === 13, 'Lower wire did not feed the upper branch');
	placeAndSettle($world, ['2:1:0' => VanillaBlocks::AIR()]);
	checkWire($world->getBlockAt(0, 2, 0)->getOutputSignalStrength() === 0, 'Stacked circuit failed to decay');
}
echo "OK   simultaneous upper and lower dust branches, uphill-only support and decay\n";

// Load a neighbouring chunk after a tracked source has settled. The source
// will not change again. Its signal still has to reach dust across the border.
foreach ([[-1, 0, 1], [-2, -1, 0], [14, 15, 16], [15, 16, 17]] as [$x, $relay, $target]) {
	$edge = new WireTestWorld();
	$edge->setBlockAt($x, 1, 0, $wrongFace, false);
	$tracker->update($edge->getBlockAt($x, 1, 0));
	$edge->drainNearbyUpdates();
	$edge->setBlockAt($relay, 1, 0, $conductor, false);
	$edge->setBlockAt($target, 0, 0, VanillaBlocks::STONE(), false);
	$edge->setBlockAt($target, 1, 0, $wire, false);
	$tracker->refreshBoundary($edge, $target >> 4, 0);
	$edge->drainNearbyUpdates();
	checkWire($edge->getBlockAt($target, 1, 0)->getOutputSignalStrength() === 12, "Missed remote dust after chunk load at $target");
	$tracker->refreshBoundary($edge, $x >> 4, 0, unloading: true);
	$edge->setBlockAt($x, 1, 0, VanillaBlocks::AIR(), false);
	$edge->drainNearbyUpdates();
	checkWire($edge->getBlockAt($target, 1, 0)->getOutputSignalStrength() === 0, "Stale remote dust after unload at $target");
}
echo "OK   late neighbour chunk load and source unload across positive and negative boundaries\n";
