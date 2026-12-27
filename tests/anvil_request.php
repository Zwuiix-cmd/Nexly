<?php

/*
 * Anvil stack requests through the protocol and the real inventory manager.
 * Usage: php tests/anvil_request.php
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Anvil\AnvilTransaction;
use Nexly\Blocks\BlockMapping;
use Nexly\Blocks\Vanilla\NativeBlockAdapter;
use Nexly\Blocks\Vanilla\NexlyAnvil;
use Nexly\Listeners\AnvilListener;
use Nexly\Mappings\BlockMappings;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\block\Anvil;
use pocketmine\block\Block;
use pocketmine\block\inventory\AnvilInventory;
use pocketmine\block\VanillaBlocks;
use pocketmine\entity\AttributeMap;
use pocketmine\entity\ExperienceManager;
use pocketmine\entity\Location;
use pocketmine\entity\object\FallingBlock;
use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\inventory\ArmorInventory;
use pocketmine\inventory\CallbackInventoryListener;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\PlayerCraftingInventory;
use pocketmine\inventory\PlayerCursorInventory;
use pocketmine\inventory\PlayerInventory;
use pocketmine\inventory\PlayerOffHandInventory;
use pocketmine\inventory\transaction\TransactionValidationException;
use pocketmine\item\Durable;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\handler\PacketHandler;
use pocketmine\network\mcpe\InventoryManager;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\ContainerClosePacket;
use pocketmine\network\mcpe\protocol\InventorySlotPacket;
use pocketmine\network\mcpe\protocol\ItemStackRequestPacket;
use pocketmine\network\mcpe\protocol\ItemStackResponsePacket;
use pocketmine\network\mcpe\protocol\PlayerAuthInputPacket;
use pocketmine\network\mcpe\protocol\serializer\BitSet;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\InputMode;
use pocketmine\network\mcpe\protocol\types\InteractionMode;
use pocketmine\network\mcpe\protocol\types\ItemInteractionData;
use pocketmine\network\mcpe\protocol\types\PlayerAction;
use pocketmine\network\mcpe\protocol\types\PlayerAuthInputFlags;
use pocketmine\network\mcpe\protocol\types\PlayerBlockAction;
use pocketmine\network\mcpe\protocol\types\PlayMode;
use pocketmine\network\mcpe\protocol\types\inventory\ContainerIds;
use pocketmine\network\mcpe\protocol\types\inventory\ContainerUIIds as UI;
use pocketmine\network\mcpe\protocol\types\inventory\FullContainerName;
use pocketmine\network\mcpe\protocol\types\inventory\HandSlot;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use pocketmine\network\mcpe\protocol\types\inventory\PredictedResult;
use pocketmine\network\mcpe\protocol\types\inventory\TriggerType;
use pocketmine\network\mcpe\protocol\types\inventory\UseItemTransactionData;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\CraftingConsumeInputStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\CraftRecipeOptionalStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\DeprecatedCraftingResultsStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequest;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequestSlotInfo;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\PlaceStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\TakeStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackresponse\ItemStackResponse;
use pocketmine\network\mcpe\protocol\types\inventory\stackresponse\ItemStackResponseSlotInfo;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\utils\Utils;
use pocketmine\world\Position;
use pocketmine\world\sound\AnvilBreakSound;
use pocketmine\world\sound\AnvilUseSound;
use pocketmine\world\sound\Sound;
use pocketmine\world\World;

final class AnvilRequestWorld extends World{
	private Block $block;
	/** @var Player[] */
	public array $testPlayers = [];

	public function getPlayers() : array{
		return $this->testPlayers;
	}

	public function __construct(){
		$this->block = VanillaBlocks::ANVIL();
	}

	public function getBlock(Vector3 $pos, bool $cached = true, bool $addToCache = true) : Block{
		return clone $this->block;
	}

	public function getTile(Vector3 $pos) : ?\pocketmine\block\tile\Tile{
		return null;
	}

	public function setBlock(Vector3 $pos, Block $block, bool $update = true) : void{
		$this->block = clone $block;
	}

	/** @var class-string<Sound>[] */
	public array $sounds = [];

	public function addSound(Vector3 $pos, Sound $sound, ?array $players = null) : void{
		$this->sounds[] = $sound::class;
	}
}

final class AnvilRequestHandler extends PacketHandler{
	/** @var int[] */
	public array $forwarded = [];
	/** @var PlayerAuthInputPacket[] */
	public array $authInputs = [];

	public function handlePlayerAuthInput(PlayerAuthInputPacket $packet) : bool{
		$this->authInputs[] = $packet;
		return true;
	}

	public function handleItemStackRequest(ItemStackRequestPacket $packet) : bool{
		foreach($packet->getRequests() as $request){
			$this->forwarded[] = $request->getRequestId();
		}
		return true;
	}
}

final class AnvilRequestSession extends NetworkSession{
	/** @var ClientboundPacket[] */
	public array $sent = [];
	public readonly AnvilRequestHandler $testHandler;
	private readonly InventoryManager $inventoryManager;
	private readonly Logger $testLogger;

	public function __construct(private readonly Player $testPlayer){
		$this->testHandler = new AnvilRequestHandler();
		$this->testLogger = new class extends SimpleLogger{
			public array $failures = [];
			public function log($level, $message){}
			public function logException(Throwable $e, $trace = null){
				$this->failures[] = $e->getMessage();
			}
		};
		$this->inventoryManager = new InventoryManager($testPlayer, $this);
	}

	public function getPlayer() : ?Player{
		return $this->testPlayer;
	}

	public function getInvManager() : ?InventoryManager{
		return $this->inventoryManager;
	}

	public function getHandler() : ?PacketHandler{
		return $this->testHandler;
	}

	public function getLogger() : Logger{
		return $this->testLogger;
	}

	public function getTypeConverter() : TypeConverter{
		return TypeConverter::getInstance();
	}

	public function sendDataPacket(ClientboundPacket $packet, bool $immediate = false) : bool{
		$this->sent[] = $packet;
		return true;
	}
}

final class AnvilRequestPlayer extends Player{
	public function __construct(AnvilInventory $window, bool $creative, float $distance){
		$this->attributeMap = new AttributeMap();
		$this->location = new Location($distance, 0, 0, $window->getHolder()->getWorld(), 0, 0);
		$this->gamemode = $creative ? GameMode::CREATIVE : GameMode::SURVIVAL;
		$this->inventory = new PlayerInventory($this);
		$this->offHandInventory = new PlayerOffHandInventory($this);
		$this->armorInventory = new ArmorInventory($this);
		$this->cursorInventory = new PlayerCursorInventory($this);
		$this->craftingGrid = new PlayerCraftingInventory($this);
		$this->xpManager = new ExperienceManager($this);
		$this->xpManager->setXpAndProgressNoEvent(10, 0.0);
		$this->currentWindow = $window;
		$this->networkSession = new AnvilRequestSession($this);
		$this->logger = $this->networkSession->getLogger();
		foreach([$window, $this->inventory, $this->cursorInventory] as $inventory){
			$inventory->onOpen($this);
		}
	}

	public function __destruct(){
	}
}

$failures = 0;
function check(string $label, mixed $expected, mixed $actual) : void{
	global $failures;
	if($expected !== $actual){
		$failures++;
		echo "FAIL $label: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . PHP_EOL;
	}
}

/** Find deterministic draws in the CLI process only. */
function rollSeed(float $min, float $max) : int{
	for($seed = 1; $seed <= 10000; ++$seed){
		mt_srand($seed);
		$roll = Utils::getRandomFloat();
		if($roll >= $min && $roll < $max){
			return $seed;
		}
	}
	throw new RuntimeException("No seed found for the requested interval");
}

function checkEvacuated(string $label, Player $player) : void{
	$evacuated = [];
	foreach($player->getInventory()->getContents() as $item){
		$evacuated[] = [$item->getTypeId(), $item->getCount(), $item instanceof Durable ? $item->getDamage() : null];
	}
	$expected = [
		[VanillaItems::DIAMOND_SWORD()->getTypeId(), 1, 0],
		[VanillaItems::DIAMOND()->getTypeId(), 7, null],
	];
	sort($expected);
	sort($evacuated);
	check("$label returns the repaired sword and seven diamonds exactly once", $expected, $evacuated);
}

/** @return array{AnvilRequestPlayer, AnvilInventory, AnvilRequestSession} */
function fixture(bool $creative = false, float $distance = 1.0, string $inputName = "", int $materials = 10) : array{
	$world = new AnvilRequestWorld();
	$window = new AnvilInventory(new Position(0, 0, 0, $world));
	$player = new AnvilRequestPlayer($window, $creative, $distance);
	$window->setItem(AnvilInventory::SLOT_INPUT, VanillaItems::DIAMOND_SWORD()->setDamage(1000)->setCustomName($inputName));
	$window->setItem(AnvilInventory::SLOT_MATERIAL, VanillaItems::DIAMOND()->setCount($materials));
	$session = $player->getNetworkSession();
	$manager = $session->getInvManager();
	$manager->onCurrentWindowChange($window);
	$manager->syncContents($player->getInventory());
	$manager->syncContents($player->getCursorInventory());
	$session->sent = [];
	return [$player, $window, $session];
}

function slot(int $container, int $slot, int $stackId, ?int $dynamicId = null) : ItemStackRequestSlotInfo{
	return new ItemStackRequestSlotInfo(new FullContainerName($container, $dynamicId), $slot, $stackId);
}

/** Cinnabar order is optional recipe, material, input, then take or place. */
function cinnabarRequest(
	AnvilInventory $window,
	InventoryManager $manager,
	?string $name = null,
	int $destination = UI::CURSOR,
	int $destinationSlot = 0,
	int $materialCount = 3,
	int $outputCount = 1,
	int $destinationId = 0,
	?int $inputId = null,
	?int $outputId = null,
) : ItemStackRequest{
	$requestId = -5;
	$inputId ??= $manager->getItemStackInfo($window, AnvilInventory::SLOT_INPUT)->getStackId();
	$materialId = $manager->getItemStackInfo($window, AnvilInventory::SLOT_MATERIAL)->getStackId();
	$source = slot(UI::CREATED_OUTPUT, 50, $outputId ?? $requestId);
	$target = slot($destination, $destinationSlot, $destinationId);
	$transfer = $destination === UI::CURSOR
		? new TakeStackRequestAction($outputCount, $source, $target)
		: new PlaceStackRequestAction($outputCount, $source, $target);
	$actions = [new CraftRecipeOptionalStackRequestAction(0, 0)];
	if($materialCount > 0){
		$actions[] = new CraftingConsumeInputStackRequestAction($materialCount, slot(UI::ANVIL_MATERIAL, 2, $materialId));
	}
	$actions[] = new CraftingConsumeInputStackRequestAction(1, slot(UI::ANVIL_INPUT, 1, $inputId));
	$actions[] = $transfer;
	return new ItemStackRequest($requestId, $actions, $name === null ? [] : [$name], -1);
}

/** @return array{AnvilRequestPlayer, AnvilInventory, AnvilRequestSession} */
function splitFixture(int $existingCount = 60, string $existingName = "Bundle") : array{
	[$player, $window, $session] = fixture(materials: 0);
	$window->setItem(AnvilInventory::SLOT_INPUT, VanillaItems::STICK()->setCount(12));
	$player->getInventory()->setItem(8, VanillaItems::STICK()->setCount($existingCount)->setCustomName($existingName));
	return [$player, $window, $session];
}

/** @param list<array{int, ItemStackRequestSlotInfo}> $destinations Count and destination */
function splitRequest(AnvilInventory $window, InventoryManager $manager, array $destinations) : ItemStackRequest{
	$requestId = -5;
	$inputId = $manager->getItemStackInfo($window, AnvilInventory::SLOT_INPUT)->getStackId();
	$source = slot(UI::CREATED_OUTPUT, 50, $requestId);
	$actions = [
		new CraftRecipeOptionalStackRequestAction(0, 0),
		new CraftingConsumeInputStackRequestAction(12, slot(UI::ANVIL_INPUT, 1, $inputId)),
	];
	foreach($destinations as [$count, $target]){
		$actions[] = $target->getContainerName()->getContainerId() === UI::CURSOR
			? new TakeStackRequestAction($count, $source, $target)
			: new PlaceStackRequestAction($count, $source, $target);
	}
	return new ItemStackRequest($requestId, $actions, ["Bundle"], -1);
}

function deliver(AnvilRequestSession $session, ItemStackRequest ...$requests) : DataPacketReceiveEvent{
	$writer = new ByteBufferWriter();
	ItemStackRequestPacket::create($requests)->encode($writer);
	$decoded = new ItemStackRequestPacket();
	$decoded->decode(new ByteBufferReader($writer->getData()));
	$event = new DataPacketReceiveEvent($session, $decoded);
	(new AnvilListener())->receive($event);
	return $event;
}

function authInput(?ItemStackRequest $request) : PlayerAuthInputPacket{
	$flags = new BitSet(PlayerAuthInputFlags::NUMBER_OF_FLAGS);
	$flags->set(PlayerAuthInputFlags::START_SNEAKING, true);
	$flags->set(PlayerAuthInputFlags::START_JUMPING, true);
	$block = new BlockPosition(2, 64, 3);
	$movement = new Vector3(1.25, 65.5, 2.75);
	$interaction = UseItemTransactionData::new(
		[], UseItemTransactionData::ACTION_CLICK_BLOCK, TriggerType::PLAYER_INPUT, $block, 1, 4,
		HandSlot::MAINHAND, ItemStackWrapper::legacy(TypeConverter::getInstance()->coreItemStackToNet(VanillaItems::STICK())),
		$movement, new Vector3(0.25, 0.5, 0.75), 0, PredictedResult::SUCCESS, 0
	);
	return PlayerAuthInputPacket::create(
		$movement, 30, 60, 75, 0.25, -0.5, $flags, InputMode::MOUSE_KEYBOARD, PlayMode::NORMAL,
		InteractionMode::CROSSHAIR, new Vector2(30, 60), 123, new Vector3(0.125, 0.25, 0.5),
		new ItemInteractionData(-7, null, $interaction), $request,
		[new PlayerBlockAction(PlayerAction::ABORT_BREAK, $block, 1)], null, 0.75, -0.25,
		new Vector3(0.5, 0, 0.5), new Vector2(0.25, -0.75)
	);
}

function authBytes(PlayerAuthInputPacket $packet) : string{
	$writer = new ByteBufferWriter();
	$packet->encode($writer);
	return $writer->getData();
}

function deliverAuth(AnvilRequestSession $session, ItemStackRequest $request) : PlayerAuthInputPacket{
	$decoded = new PlayerAuthInputPacket();
	$decoded->decode(new ByteBufferReader(authBytes(authInput($request))));
	check("auth request bit decoded", true, $decoded->getInputFlags()->get(PlayerAuthInputFlags::PERFORM_ITEM_STACK_REQUEST));

	$event = new DataPacketReceiveEvent($session, $decoded);
	$listener = new AnvilListener();
	$listener->receive($event);
	check("auth movement packet is not cancelled", false, $event->isCancelled());
	if (!$event->isCancelled()) {
		$decoded->handle($session->testHandler);
	}
	check("auth packet reaches handler once", [$decoded], $session->testHandler->authInputs);
	return $decoded;
}

function result(AnvilRequestSession $session) : ItemStackResponse{
	$responses = array_values(array_filter($session->sent, fn(ClientboundPacket $packet) => $packet instanceof ItemStackResponsePacket));
	check("one response packet", 1, count($responses));
	$writer = new ByteBufferWriter();
	$responses[0]->encode($writer);
	$decoded = new ItemStackResponsePacket();
	$decoded->decode(new ByteBufferReader($writer->getData()));
	check("one response entry", 1, count($decoded->getResponses()));
	return $decoded->getResponses()[0];
}

/** @return array<int, array<int, ItemStackResponseSlotInfo>> */
function responseSlots(ItemStackResponse $response) : array{
	$slots = [];
	foreach($response->getContainerInfos() ?? [] as $container){
		foreach($container->getSlots() as $slot){
			$slots[$container->getContainerName()->getContainerId()][$slot->getSlot()] = $slot;
		}
	}
	return $slots;
}

/** @param array{AnvilRequestPlayer, AnvilInventory, AnvilRequestSession} $fixture */
function rejected(string $case, array $fixture, ItemStackRequest $request, bool $embedded = false) : void{
	[$player, $window, $session] = $fixture;
	$inputBefore = $window->getItem(AnvilInventory::SLOT_INPUT);
	$materialBefore = $window->getItem(AnvilInventory::SLOT_MATERIAL);
	$xp = $player->getXpManager()->getXpLevel();
	if ($embedded) {
		$auth = deliverAuth($session, $request);
		check("$case keeps all foreign fields", true, authBytes($auth) === authBytes(authInput(null)));
	} else {
		check("$case intercepted", true, deliver($session, $request)->isCancelled());
	}
	$response = result($session);
	check("$case failed", ItemStackResponse::RESULT_ERROR, $response->getResult());
	check("$case retains request ID", $request->getRequestId(), $response->getRequestId());
	check("$case carries no slot updates", null, $response->getContainerInfos());
	check("$case leaves input intact", true, $inputBefore->equalsExact($window->getItem(AnvilInventory::SLOT_INPUT)));
	check("$case leaves material intact", true, $materialBefore->equalsExact($window->getItem(AnvilInventory::SLOT_MATERIAL)));
	check("$case leaves XP intact", $xp, $player->getXpManager()->getXpLevel());

	$session->sent = [];
	$session->getInvManager()->flushPendingUpdates();
	$anvilSlots = [];
	foreach($session->sent as $packet){
		if($packet instanceof InventorySlotPacket && $packet->windowId === ContainerIds::UI){
			$anvilSlots[$packet->inventorySlot] = $packet->item->getItemStack()->getCount();
		}
	}
	check("$case resync sends input slot", $inputBefore->getCount(), $anvilSlots[1] ?? null);
	check("$case resync sends material slot", $materialBefore->getCount(), $anvilSlots[2] ?? null);
}

$registry = BlockMappings::getInstance();
$marker = (new ReflectionClass(BlockMapping::class))->newInstanceWithoutConstructor();
$registry->setMappings(["minecraft:anvil" => $marker]);

[$player, $window, $session] = fixture(inputName: "Old");
$manager = $session->getInvManager();
$request = cinnabarRequest($window, $manager);
check("Cinnabar cursor take intercepted", true, deliver($session, $request)->isCancelled());
$response = result($session);
check("cursor take succeeds", ItemStackResponse::RESULT_OK, $response->getResult());
check("cursor take preserves request ID", -5, $response->getRequestId());
$slots = responseSlots($response);
check("input cleared in response", 0, ($slots[UI::ANVIL_INPUT][1] ?? null)?->getCount());
check("real material count in response", 7, ($slots[UI::ANVIL_MATERIAL][2] ?? null)?->getCount());
check("real result count in response", 1, ($slots[UI::CURSOR][0] ?? null)?->getCount());
check("absent filter text clears custom name", "", ($slots[UI::CURSOR][0] ?? null)?->getCustomName());
check("cursor response identifies result stack", $manager->getItemStackInfo($player->getCursorInventory(), 0)?->getStackId(), ($slots[UI::CURSOR][0] ?? null)?->getItemStackId());
check("cursor result has authoritative damage", 0, $player->getCursorInventory()->getItem(0)->getDamage());
check("cursor result charges XP including name clearance", 6, $player->getXpManager()->getXpLevel());

[$player, $window, $session] = fixture(true);
$request = cinnabarRequest($window, $session->getInvManager(), "Lame", UI::INVENTORY, 12);
$ordinary = new ItemStackRequest(-7, [
	new TakeStackRequestAction(1, slot(UI::HOTBAR, 0, 0), slot(UI::CURSOR, 0, 0)),
], [], -1);
check("batch including Cinnabar place intercepted", true, deliver($session, $ordinary, $request)->isCancelled());
check("ordinary request forwarded separately", [-7], $session->testHandler->forwarded);
$response = result($session);
check("shift place succeeds", ItemStackResponse::RESULT_OK, $response->getResult());
$slots = responseSlots($response);
check("inventory response slot", 12, ($slots[UI::INVENTORY][12] ?? null)?->getSlot());
check("rename in inventory response", "Lame", ($slots[UI::INVENTORY][12] ?? null)?->getCustomName());
check("real inventory result renamed", "Lame", $player->getInventory()->getItem(12)->getCustomName());
check("creative shift place preserves XP", 10, $player->getXpManager()->getXpLevel());

[$player, $window, $session] = splitFixture();
$manager = $session->getInvManager();
$mergedId = $manager->getItemStackInfo($player->getInventory(), 8)->getStackId();
$request = splitRequest($window, $manager, [
	[4, slot(UI::INVENTORY, 8, $mergedId)],
	[8, slot(UI::INVENTORY, 13, 0)],
]);
check("split and merge intercepted", true, deliver($session, $request)->isCancelled());
$response = result($session);
check("split and merge accepted", ItemStackResponse::RESULT_OK, $response->getResult());
$slots = responseSlots($response);
check("merged count in response", 64, ($slots[UI::INVENTORY][8] ?? null)?->getCount());
check("split count in response", 8, ($slots[UI::INVENTORY][13] ?? null)?->getCount());
check("merged count in inventory", 64, $player->getInventory()->getItem(8)->getCount());
check("split count in inventory", 8, $player->getInventory()->getItem(13)->getCount());
check("split and merge charges once", 9, $player->getXpManager()->getXpLevel());

foreach([
	"overfilled destination" => [5, 7, UI::INVENTORY, 13, 0],
	"overclaimed total" => [4, 9, UI::INVENTORY, 13, 0],
	"underclaimed total" => [4, 7, UI::INVENTORY, 13, 0],
	"duplicate slot through alias" => [4, 8, UI::HOTBAR, 8, null],
	"invalid hotbar slot" => [4, 8, UI::HOTBAR, 13, 0],
	"mixed cursor and inventory" => [4, 8, UI::CURSOR, 0, 0],
	"stale second destination" => [4, 8, UI::INVENTORY, 13, 999],
	"zero transfer count" => [4, 0, UI::INVENTORY, 13, 0],
] as $case => [$first, $second, $container, $index, $stackId]){
	$fixture = splitFixture();
	[$player, $window, $session] = $fixture;
	$manager = $session->getInvManager();
	$mergedId = $manager->getItemStackInfo($player->getInventory(), 8)->getStackId();
	$request = splitRequest($window, $manager, [
		[$first, slot(UI::INVENTORY, 8, $mergedId)],
		[$second, slot($container, $index, $stackId ?? $mergedId)],
	]);
	rejected($case, $fixture, $request);
	check("$case leaves first destination intact", 60, $player->getInventory()->getItem(8)->getCount());
	check("$case leaves empty destination intact", true, $player->getInventory()->getItem(13)->isNull());
}

$fixture = splitFixture();
[, $window, $session] = $fixture;
$manager = $session->getInvManager();
rejected("mixing transfers after taking to cursor", $fixture, splitRequest($window, $manager, [
	[4, slot(UI::CURSOR, 0, 0)],
	[8, slot(UI::INVENTORY, 13, 0)],
]));
rejected("dynamic destination", $fixture, splitRequest($window, $manager, [
	[12, slot(UI::INVENTORY, 13, 0, 1)],
]));

$fixture = splitFixture(existingName: "Different");
[$player, $window, $session] = $fixture;
$manager = $session->getInvManager();
$incompatibleId = $manager->getItemStackInfo($player->getInventory(), 8)->getStackId();
rejected("different NBT in merge destination", $fixture, splitRequest($window, $manager, [
	[8, slot(UI::INVENTORY, 13, 0)],
	[4, slot(UI::INVENTORY, 8, $incompatibleId)],
]));
check("incompatible merge leaves other output slot empty", true, $player->getInventory()->getItem(13)->isNull());

foreach([
	"stale input" => ["inputId" => 999],
	"wrong predicted output request ID" => ["outputId" => -7],
	"positive output ID without a server preview" => ["outputId" => 1],
	"wrong material quantity" => ["materialCount" => 2],
	"wrong output quantity" => ["outputCount" => 2],
	"invalid destination" => ["destination" => UI::OFFHAND],
	"wrong destination slot" => ["destinationSlot" => 1],
	"stale destination" => ["destinationId" => 999],
	"invalid control character" => ["name" => "bad\nname"],
	"overlong name" => ["name" => str_repeat("é", 51)],
] as $label => $changes){
	$fixture = fixture();
	[, $window, $session] = $fixture;
	$request = cinnabarRequest($window, $session->getInvManager(), ...$changes);
	rejected($label, $fixture, $request);
}

$fixture = fixture();
[, $window, $session] = $fixture;
$request = cinnabarRequest($window, $session->getInvManager());
$actions = $request->getActions();
array_splice($actions, 1, 0, [new DeprecatedCraftingResultsStackRequestAction([], 1)]);
rejected("deprecated client result", $fixture, new ItemStackRequest(-5, $actions, [], -1));

$actions = $request->getActions();
$actions[0] = new CraftRecipeOptionalStackRequestAction(0, 1);
rejected("missing filter index", $fixture, new ItemStackRequest(-5, $actions, ["Blade"], -1));

$actions = $request->getActions();
$actions[1] = $actions[2];
rejected("duplicate input", $fixture, new ItemStackRequest(-5, $actions, [], -1));

$fixture = fixture();
[$player, $window, $session] = $fixture;
$player->getXpManager()->setXpAndProgressNoEvent(2, 0.0);
rejected("insufficient levels", $fixture, cinnabarRequest($window, $session->getInvManager()));

$fixture = fixture();
[$player, $window, $session] = $fixture;
$player->getCursorInventory()->setItem(0, VanillaItems::STICK());
$manager = $session->getInvManager();
$actualCursorId = $manager->getItemStackInfo($player->getCursorInventory(), 0)->getStackId();
rejected("occupied cursor", $fixture, cinnabarRequest($window, $manager, destinationId: $actualCursorId));
check("occupied cursor is unchanged", VanillaItems::STICK()->getTypeId(), $player->getCursorInventory()->getItem(0)->getTypeId());

[$player, $window, $session] = fixture(materials: 0);
$request = cinnabarRequest($window, $session->getInvManager(), "Rename only", materialCount: 0);
check("rename only intercepted", true, deliver($session, $request)->isCancelled());
$response = result($session);
check("rename only succeeds", ItemStackResponse::RESULT_OK, $response->getResult());
check("rename only has no material slot response", false, isset(responseSlots($response)[UI::ANVIL_MATERIAL]));
check("rename only costs one level", 9, $player->getXpManager()->getXpLevel());

$fixture = fixture(false, 9.0);
[, $window, $session] = $fixture;
rejected("out of reach", $fixture, cinnabarRequest($window, $session->getInvManager()));

[, $window, $session] = fixture();
check("ordinary request alone remains with PocketMine", false, deliver($session, $ordinary)->isCancelled());
check("ordinary request alone emits no custom response", [], $session->sent);
[$player, $window, $session] = fixture();
$request = cinnabarRequest($window, $session->getInvManager(), "Embedded");
$auth = deliverAuth($session, $request);
check("embedded request removed from native handler", null, $auth->getItemStackRequest());
check("embedded request flag cleared", false, $auth->getInputFlags()->get(PlayerAuthInputFlags::PERFORM_ITEM_STACK_REQUEST));
check("motion, independent flags, block actions and item interaction match exactly", true, authBytes($auth) === authBytes(authInput(null)));
check("embedded request succeeds", ItemStackResponse::RESULT_OK, result($session)->getResult());
check("embedded request charges once", 6, $player->getXpManager()->getXpLevel());
check("embedded repair consumes three materials", 7, $window->getItem(AnvilInventory::SLOT_MATERIAL)->getCount());
check("embedded result reaches cursor", "Embedded", $player->getCursorInventory()->getItem(0)->getCustomName());

$fixture = fixture();
[, $window, $session] = $fixture;
$request = cinnabarRequest($window, $session->getInvManager(), materialCount: 2);
rejected("embedded bad material count", $fixture, $request, embedded: true);

[, $window, $session] = fixture();
$auth = deliverAuth($session, $ordinary);
check("ordinary embedded request stays byte-identical", true, authBytes($auth) === authBytes(authInput($ordinary)));
check("ordinary embedded request has no custom response", [], $session->sent);

// Closure so the fixture variables used by the unmapped checks below are left untouched.
(static function() use ($registry, $marker) : void{
	$registry->setMappings(["minecraft:anvil" => $marker, "minecraft:chipped_anvil" => $marker, "minecraft:damaged_anvil" => $marker]);

	$seeds = ["low" => rollSeed(0.0, 0.12), "high" => rollSeed(0.12, 1.0)];

	// [initial damage, roll, creative, refused, expected damage (null = broken), expected sounds]
	foreach([
		"wear 0 to 1" => [0, "low", false, false, 1, [AnvilUseSound::class]],
		"wear 1 to 2" => [1, "low", false, false, 2, [AnvilUseSound::class]],
		"high roll at 0" => [0, "high", false, false, 0, [AnvilUseSound::class]],
		"high roll at 2" => [2, "high", false, false, 2, [AnvilUseSound::class]],
		"creative" => [2, "low", true, false, 2, [AnvilUseSound::class]],
		"refused" => [2, "low", false, true, 2, []],
		"break" => [2, "low", false, false, null, [AnvilBreakSound::class]],
	] as $label => [$damage, $roll, $creative, $refused, $expectedDamage, $expectedSounds]){
		[$player, $window, $session] = fixture($creative);
		$world = $window->getHolder()->getWorld();
		$world->setBlock($window->getHolder(), VanillaBlocks::ANVIL()->setFacing(Facing::WEST)->setDamage($damage));
		$request = cinnabarRequest($window, $session->getInvManager(), materialCount: $refused ? 2 : 3);

		// Other users of anvils: one on the same block, one on the block to the east.
		$others = [];
		if($expectedDamage === null){
			foreach(["near" => $window->getHolder(), "east" => new Position(1, 0, 0, $world)] as $where => $holder){
				$otherWindow = new AnvilInventory($holder);
				$other = new AnvilRequestPlayer($otherWindow, false, 1.0);
				$otherWindow->setItem(AnvilInventory::SLOT_INPUT, VanillaItems::STICK()->setCount(3));
				$other->getNetworkSession()->getInvManager()->onCurrentWindowChange($otherWindow);
				$world->testPlayers[] = $other;
				$others[$where] = [$other, $otherWindow];
			}
		}

		mt_srand($seeds[$roll]);
		check("$label intercepted", true, deliver($session, $request)->isCancelled());
		$response = result($session);
		check("$label result", $refused ? ItemStackResponse::RESULT_ERROR : ItemStackResponse::RESULT_OK, $response->getResult());
		check("$label sounds", $expectedSounds, $world->sounds);

		$block = $world->getBlock($window->getHolder());
		if($expectedDamage !== null){
			check("$label keeps an anvil", true, $block instanceof Anvil);
			if($block instanceof Anvil){
				check("$label damage", $expectedDamage, $block->getDamage());
				check("$label facing", Facing::WEST, $block->getFacing());
			}
			check("$label keeps window open", $window, $player->getCurrentWindow());
			continue;
		}

		check("$label removes the block", VanillaBlocks::AIR()->getTypeId(), $block->getTypeId());
		check("$label closes the window", null, $player->getCurrentWindow());
		$responseAt = $closeAt = null;
		foreach($session->sent as $index => $packet){
			if($packet instanceof ItemStackResponsePacket){
				$responseAt = $index;
			}elseif($packet instanceof ContainerClosePacket){
				$closeAt = $index;
			}
		}
		check("$label sends a close packet", true, $closeAt !== null);
		check("$label answers before closing", true, $responseAt !== null && $closeAt !== null && $responseAt < $closeAt);
		check("$label empties cursor", true, $player->getCursorInventory()->getItem(0)->isNull());
		check("$label empties anvil", [], $window->getContents());
		checkEvacuated($label, $player);

		$contents = static fn(Inventory $inventory) : array => array_values(array_map(
			static fn($item) => [$item->getTypeId(), $item->getCount()], $inventory->getContents()
		));
		$sticks = [[VanillaItems::STICK()->getTypeId(), 3]];
		[$near, $nearWindow] = $others["near"];
		check("$label closes the window on the same block", null, $near->getCurrentWindow());
		check("$label returns the nearby items exactly once", $sticks, $contents($near->getInventory()));
		check("$label empties the nearby anvil", [], $contents($nearWindow));
		[$east, $eastWindow] = $others["east"];
		check("$label keeps the eastern window open", $eastWindow, $east->getCurrentWindow());
		check("$label keeps the eastern anvil items", $sticks, $contents($eastWindow));
		check("$label gives the eastern player nothing", [], $contents($east->getInventory()));
	}
})();

// A breaking repair answers the batch before closing and stops further slot moves.
(static function() use ($ordinary) : void{
	[$player, $window, $session] = fixture();
	$world = $window->getHolder()->getWorld();
	$world->setBlock($window->getHolder(), VanillaBlocks::ANVIL()->setDamage(2));
	$first = cinnabarRequest($window, $session->getInvManager());
	$second = new ItemStackRequest(-9, $first->getActions(), [], -1);

	mt_srand(rollSeed(0.0, 0.12));
	check("break batch intercepted", true, deliver($session, $first, $ordinary, $second)->isCancelled());

	$results = $responseAt = $closeAt = [];
	foreach($session->sent as $index => $packet){
		if($packet instanceof ContainerClosePacket){
			$closeAt[] = $index;
		}elseif($packet instanceof ItemStackResponsePacket){
			$responseAt[] = $index;
			$writer = new ByteBufferWriter();
			$packet->encode($writer);
			$decoded = new ItemStackResponsePacket();
			$decoded->decode(new ByteBufferReader($writer->getData()));
			foreach($decoded->getResponses() as $response){
				$results[] = [$response->getRequestId(), $response->getResult()];
			}
		}
	}
	check("break batch responses", [
		[-5, ItemStackResponse::RESULT_OK],
		[-7, ItemStackResponse::RESULT_ERROR],
		[-9, ItemStackResponse::RESULT_ERROR],
	], $results);
	check("break batch closes once", 1, count($closeAt));
	check("break batch answers before closing", true, $responseAt !== [] && $closeAt !== [] && max($responseAt) < min($closeAt));
	check("break batch forwards nothing", [], $session->testHandler->forwarded);
	check("break batch charges XP once", 7, $player->getXpManager()->getXpLevel());
	check("break batch closes the window", null, $player->getCurrentWindow());
	check("break batch empties cursor", true, $player->getCursorInventory()->getItem(0)->isNull());
	check("break batch empties anvil", [], $window->getContents());
	checkEvacuated("break batch", $player);
})();

// Even a callback failure after evacuation cannot restore into a detached window.
$testClose = static function(bool $failAfterClose) : void{
	[$player, $window] = fixture();
	$pos = $window->getHolder();

	$seen = null;
	$listener = CallbackInventoryListener::onAnyChange(static function() use (&$listener, &$seen, $player, $window, $failAfterClose) : void{
		$window->getListeners()->remove($listener);
		$result = $player->getCursorInventory()->getItem(0);
		$seen = [
			$window->getItem(AnvilInventory::SLOT_MATERIAL)->getCount(),
			$result->getTypeId(),
			$result instanceof Durable ? $result->getDamage() : null,
		];
		$player->removeCurrentWindow();
		if($failAfterClose){
			throw new RuntimeException("Simulated failure after evacuation");
		}
	});
	$window->getListeners()->add($listener);

	$transaction = new AnvilTransaction($player, $window, [[$player->getCursorInventory(), 0, 1]], null, $pos->getWorld()->getBlock($pos)->getStateId());
	$failure = null;
	try{
		$transaction->execute();
	}catch(TransactionValidationException $e){
		$failure = $e->getMessage();
	}
	check("reentrant close execution succeeds", null, $failure);
	check("reentrant close sees every change applied", [7, VanillaItems::DIAMOND_SWORD()->getTypeId(), 0], $seen);
	check("reentrant close closes the window", null, $player->getCurrentWindow());
	check("reentrant close charges XP once", 7, $player->getXpManager()->getXpLevel());
	check("reentrant close empties cursor", true, $player->getCursorInventory()->getItem(0)->isNull());
	check("reentrant close empties anvil", [], $window->getContents());
	checkEvacuated("reentrant close", $player);
	check("post-close error is logged", $failAfterClose ? ["Simulated failure after evacuation"] : [], $player->getNetworkSession()->getLogger()->failures);
};
$testClose(false);
$testClose(true);

// Mining the workstation returns the original items, without applying a repair.
(static function() : void{
	[$player, $window] = fixture();
	$world = $window->getHolder()->getWorld();
	$world->testPlayers = [$player];
	$block = NativeBlockAdapter::adapt(VanillaBlocks::ANVIL());
	$block->position($world, 0, 0, 0);
	check("mined anvil removes the block", true, $block->onBreak(VanillaItems::DIAMOND_PICKAXE()));
	check("mined anvil closes the window", null, $player->getCurrentWindow());
	check("mined anvil empties input slots", [], $window->getContents());
	check("mined anvil keeps XP", 10, $player->getXpManager()->getXpLevel());
	$inventory = $player->getInventory();
	check("mined anvil returns the damaged sword", true, $inventory->contains(VanillaItems::DIAMOND_SWORD()->setDamage(1000)));
	check("mined anvil returns every diamond", true, $inventory->contains(VanillaItems::DIAMOND()->setCount(10)));
})();

// A transaction validated against an anvil must not execute once the block was replaced.
(static function() : void{
	[$player, $window] = fixture();
	$pos = $window->getHolder();
	$world = $pos->getWorld();
	$input = $window->getItem(AnvilInventory::SLOT_INPUT);
	$material = $window->getItem(AnvilInventory::SLOT_MATERIAL);
	$transaction = new AnvilTransaction($player, $window, [[$player->getCursorInventory(), 0, 1]], null, $world->getBlock($pos)->getStateId());
	$transaction->validate();
	$world->setBlock($pos, VanillaBlocks::STONE());

	$refused = false;
	try{
		$transaction->execute();
	}catch(TransactionValidationException){
		$refused = true;
	}
	check("replaced anvil refuses execution", true, $refused);
	check("replaced anvil keeps XP", 10, $player->getXpManager()->getXpLevel());
	check("replaced anvil keeps input", true, $input->equalsExact($window->getItem(AnvilInventory::SLOT_INPUT)));
	check("replaced anvil keeps material", true, $material->equalsExact($window->getItem(AnvilInventory::SLOT_MATERIAL)));
	check("replaced anvil leaves cursor empty", true, $player->getCursorInventory()->getItem(0)->isNull());
})();

// Falling wear: no roll up to one block, then 5% per fallen block.
(static function() : void{
	$seeds = ["low" => rollSeed(0.0, 0.05), "middle" => rollSeed(0.1, 0.2), "high" => rollSeed(0.96, 1.0)];
	foreach($seeds as $band => $seed){
		foreach([0, 1, 2, 4, 19, 20, 27] as $distance){
			foreach([0, 1, 2] as $damage){
				$label = "fall of $distance at damage $damage with $band roll";
				$world = new AnvilRequestWorld();
				$entity = new class($world) extends FallingBlock{
					public function __construct(World $world){
						$this->location = new Location(0, 0, 0, $world, 0, 0);
					}

					public function __destruct(){
					}
				};
				$entity->setFallDistance((float) $distance);
				$anvil = NativeBlockAdapter::adapt(VanillaBlocks::ANVIL()->setFacing(Facing::WEST)->setDamage($damage));
				check("$label uses the Nexly anvil", true, $anvil instanceof NexlyAnvil);
				if(!$anvil instanceof NexlyAnvil){
					continue;
				}

				mt_srand($seed);
				$worn = $distance > 1 && Utils::getRandomFloat() < $distance * 0.05;
				$broken = $worn && $damage === Anvil::VERY_DAMAGED;
				mt_srand($seed);
				check("$label placement", !$broken, $anvil->onHitGround($entity));
				check("$label damage", $worn && !$broken ? $damage + 1 : $damage, $anvil->getDamage());
				check("$label facing", Facing::WEST, $anvil->getFacing());
				check("$label sounds", $broken ? [AnvilBreakSound::class] : [], $world->sounds);
			}
		}
	}
})();

$registry->setMappings([]);
check("unmapped anvil left to PocketMine", false, deliver($session, cinnabarRequest($window, $session->getInvManager()))->isCancelled());
check("unmapped anvil emits no custom response", [], $session->sent);

[, $window, $session] = fixture();
$request = cinnabarRequest($window, $session->getInvManager());
$auth = deliverAuth($session, $request);
check("unmapped embedded request stays byte-identical", true, authBytes($auth) === authBytes(authInput($request)));
check("unmapped embedded request emits no custom response", [], $session->sent);

if ($failures === 0) {
	echo "OK   anvil request codec, embedded requests, inventory and resynchronization\n";
	echo "OK   anvil wear, break batch, concurrent windows, reentrant closure and 63 fall cases\n";
}
exit($failures === 0 ? 0 : 1);
