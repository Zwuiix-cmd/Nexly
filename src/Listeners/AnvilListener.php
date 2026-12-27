<?php

/*
 *  _   _           _
 * | \ | | _____  _| |_   _
 * |  \| |/ _ \ \/ / | | | |
 * | |\  |  __/>  <| | |_| |
 * |_| \_|\___/_/\_\_|\__, |
 *                    |___/
 *
 * Nexly - A modern PocketMine-MP framework for custom blocks and items.
 *
 * This project is free software: you can redistribute it and/or modify
 * it under the terms of the Apache License, Version 2.0 as published by
 * the Apache Software Foundation.
 *
 * @author Zwuiix-cmd
 * @link   https://github.com/Zwuiix-cmd/Nexly
 *
 *
 */

declare(strict_types=1);

namespace Nexly\Listeners;

use Nexly\Anvil\AnvilRequest;
use Nexly\Anvil\AnvilTransaction;
use Nexly\Blocks\Vanilla\NexlyAnvil;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Anvil;
use pocketmine\block\inventory\AnvilInventory;
use pocketmine\block\VanillaBlocks;
use pocketmine\event\Listener;
use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\transaction\TransactionCancelledException;
use pocketmine\inventory\transaction\TransactionValidationException;
use pocketmine\network\mcpe\handler\ItemStackContainerIdTranslator;
use pocketmine\network\mcpe\handler\ItemStackResponseBuilder;
use pocketmine\network\mcpe\InventoryManager;
use pocketmine\network\mcpe\protocol\ItemStackRequestPacket;
use pocketmine\network\mcpe\protocol\ItemStackResponsePacket;
use pocketmine\network\mcpe\protocol\PlayerAuthInputPacket;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\CraftRecipeOptionalStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequest;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequestSlotInfo;
use pocketmine\network\mcpe\protocol\types\inventory\stackresponse\ItemStackResponse;
use pocketmine\network\mcpe\protocol\types\PlayerAuthInputFlags;
use pocketmine\player\Player;
use pocketmine\utils\Utils;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\sound\AnvilBreakSound;
use pocketmine\world\sound\AnvilUseSound;
use ReflectionProperty;
use function array_slice;
use function count;
use function is_finite;

final class AnvilListener implements Listener
{
	/** @priority HIGHEST */
	public function receive(DataPacketReceiveEvent $event) : void
	{
		if ($event->isCancelled()) {
			return;
		}
		$packet = $event->getPacket();
		if ($packet instanceof PlayerAuthInputPacket) {
			$request = $packet->getItemStackRequest();
			if ($request === null || !self::isAnvilRequest($request)) {
				return;
			}
			$position = $packet->getPosition();
			foreach ([$position->x, $position->y, $position->z, $packet->getYaw(), $packet->getHeadYaw(), $packet->getPitch()] as $component) {
				if (!is_finite($component)) {
					return;
				}
			}
			$requests = [$request];
		} elseif ($packet instanceof ItemStackRequestPacket && count($packet->getRequests()) <= 80) {
			$requests = $packet->getRequests();
		} else {
			return;
		}
		$session = $event->getOrigin();
		$player = $session->getPlayer();
		$window = $player?->getCurrentWindow();
		$manager = $session->getInvManager();
		$handler = $session->getHandler();
		if (!$window instanceof AnvilInventory || $manager === null || $handler === null) {
			return;
		}
		$custom = false;
		foreach ($requests as $request) {
			if (self::isAnvilRequest($request)) {
				$custom = true;
				break;
			}
		}
		if (!$custom || !$window->getHolder()->isValid()) {
			return;
		}
		$pos = $window->getHolder();
		$anvil = $pos->getWorld()->getBlock($pos);
		if (!$anvil instanceof Anvil || BlockMappings::getInstance()->getMapping(
			GlobalBlockStateHandlers::getSerializer()->serializeBlock($anvil)->getName()
		) === null) {
			return;
		}

		if ($packet instanceof PlayerAuthInputPacket) {
			// PocketMine handles this packet after the receive event and has no hook for its embedded request.
			self::detachAuthInputRequest($packet);
		} else {
			$event->cancel();
		}
		foreach ($requests as $index => $request) {
			if (!self::isAnvilRequest($request)) {
				// Preserve the original ordering when a normal slot move precedes or follows the result.
				ItemStackRequestPacket::create([$request])->handle($handler);
				continue;
			}
			$finite = $player->hasFiniteResources();
			$response = $this->process($player, $window, $manager, $request, $anvil);
			$accepted = $response->getResult() === ItemStackResponse::RESULT_OK;
			$wear = $accepted && $finite && Utils::getRandomFloat() < 0.12;
			$closing = ($wear && $anvil->getDamage() === Anvil::VERY_DAMAGED) || $player->getCurrentWindow() !== $window;
			$responses = [$response];
			if ($closing && isset($requests[$index + 1])) {
				// A queued cursor move must never use items evacuated by a close.
				foreach (array_slice($requests, $index + 1) as $stale) {
					$responses[] = new ItemStackResponse(ItemStackResponse::RESULT_ERROR, $stale->getRequestId(), null);
				}
				$manager->requestSyncAll();
			}
			try {
				// Confirm the operation before closing invalidates temporary slots.
				$session->sendDataPacket(ItemStackResponsePacket::create($responses));
			} finally {
				if ($accepted) {
					$anvil = self::finishUse($window, $anvil, $wear);
				}
			}
			if ($closing) {
				break;
			}
		}
	}

	private static function isAnvilRequest(ItemStackRequest $request) : bool
	{
		return ($request->getActions()[0] ?? null) instanceof CraftRecipeOptionalStackRequestAction;
	}

	private static function detachAuthInputRequest(PlayerAuthInputPacket $packet) : void
	{
		static $embeddedRequest = null;
		$embeddedRequest ??= new ReflectionProperty(PlayerAuthInputPacket::class, "itemStackRequest");
		$embeddedRequest->setValue($packet, null);
		$packet->getInputFlags()->set(PlayerAuthInputFlags::PERFORM_ITEM_STACK_REQUEST, false);
	}

	private function process(Player $player, AnvilInventory $window, InventoryManager $manager, ItemStackRequest $request, Anvil $anvil) : ItemStackResponse
	{
		$id = $request->getRequestId();
		try {
			$craft = AnvilRequest::parse($request);
			$reply = new ItemStackResponseBuilder($id, $manager);
			foreach ($craft->consumed as $slot => $input) {
				self::checkSlot($manager, $reply, $input->getSource(), $window, $slot);
			}
			$transfers = [];
			foreach ($craft->transfers as $transfer) {
				$target = $transfer->getDestination();
				[$windowId, $slotId] = ItemStackContainerIdTranslator::translate(
					$target->getContainerName()->getContainerId(), $manager->getCurrentWindowId(), $target->getSlotId()
				);
				$resolved = $manager->locateWindowAndSlot($windowId, $slotId);
				if ($resolved === null) {
					throw new TransactionValidationException("No matching destination");
				}
				[$destination, $slot] = $resolved;
				self::checkSlot($manager, $reply, $target, $destination, $slot);
				$transfers[] = [$destination, $slot, $transfer->getCount()];
			}
			$transaction = new AnvilTransaction($player, $window, $transfers, $craft->name, $anvil->getStateId());
			$transaction->validate();
			$expected = $craft->consumed;
			foreach ($transaction->getActions() as $change) {
				if ($change->getInventory() !== $window) {
					continue;
				}
				$source = $change->getSlot();
				if (!isset($expected[$source]) || $change->getSourceItem()->getCount() - $change->getTargetItem()->getCount() !== $expected[$source]->getCount()) {
					throw new TransactionValidationException("Anvil input quantity mismatch");
				}
				unset($expected[$source]);
			}
			if ($expected !== []) {
				throw new TransactionValidationException("Unused anvil input");
			}
			$manager->setCurrentItemStackRequestId($id);
			try {
				$manager->addTransactionPredictedSlotChanges($transaction);
				$transaction->execute();
			} finally {
				$manager->syncMismatchedPredictedSlotChanges();
				$manager->setCurrentItemStackRequestId(null);
			}
		} catch (TransactionCancelledException|TransactionValidationException $e) {
			$manager->requestSyncAll();
			$player->getNetworkSession()->getLogger()->debug("Anvil request $id rejected: " . $e->getMessage());
			return new ItemStackResponse(ItemStackResponse::RESULT_ERROR, $id, null);
		}

		return $reply->build();
	}

	private static function finishUse(AnvilInventory $window, Anvil $anvil, bool $wear) : Anvil
	{
		$pos = $window->getHolder();
		if (!$pos->isValid() || $pos->getWorld()->getBlock($pos)->getStateId() !== $anvil->getStateId()) {
			return $anvil;
		}
		$world = $pos->getWorld();
		if ($wear) {
			if ($anvil->getDamage() === Anvil::VERY_DAMAGED) {
				$world->setBlock($pos, VanillaBlocks::AIR());
				try {
					$world->addSound($pos, new AnvilBreakSound());
				} finally {
					NexlyAnvil::closeAt($pos, $window);
				}
				return $anvil;
			}
			$anvil = (clone $anvil)->setDamage($anvil->getDamage() + 1);
			$world->setBlock($pos, $anvil);
		}
		$world->addSound($pos, new AnvilUseSound());
		return $anvil;
	}

	private static function checkSlot(InventoryManager $manager, ItemStackResponseBuilder $reply, ItemStackRequestSlotInfo $slot, Inventory $inventory, int $index) : void
	{
		$info = $inventory->slotExists($index) ? $manager->getItemStackInfo($inventory, $index) : null;
		$expected = $slot->getStackId();
		if ($info === null || ($expected < 0 ? $info->getRequestId() : $info->getStackId()) !== $expected) {
			throw new TransactionValidationException("Stale anvil inventory slot");
		}
		$reply->addSlot($slot->getContainerName()->getContainerId(), $slot->getSlotId());
	}
}
