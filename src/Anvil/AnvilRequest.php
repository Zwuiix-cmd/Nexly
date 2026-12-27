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

namespace Nexly\Anvil;

use pocketmine\inventory\transaction\TransactionValidationException;
use pocketmine\network\mcpe\protocol\types\inventory\ContainerUIIds as UI;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\CraftingConsumeInputStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\CraftRecipeOptionalStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequest;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\PlaceStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\TakeStackRequestAction;
use pocketmine\network\mcpe\protocol\types\inventory\UIInventorySlotOffset;
use function array_shift;
use function count;
use function in_array;
use function mb_check_encoding;
use function mb_strlen;
use function preg_match;

/**
 * The client selects a name and destination slots. The server derives the item and cost.
 */
final readonly class AnvilRequest
{
	// One recipe action, two inputs and at most one transfer per main inventory slot.
	private const MAX_ACTIONS = 1 + 2 + 36;

	/**
	 * @param array<int, CraftingConsumeInputStackRequestAction>   $consumed
	 * @param list<TakeStackRequestAction|PlaceStackRequestAction> $transfers
	 */
	private function __construct(
		public string $name,
		public array $consumed,
		public array $transfers,
	) {}

	public static function parse(ItemStackRequest $request) : self
	{
		$actions = $request->getActions();
		$actionCount = count($actions);
		$first = array_shift($actions);
		$requestId = $request->getRequestId();
		if (!$first instanceof CraftRecipeOptionalStackRequestAction || $requestId >= 0 || $actionCount > self::MAX_ACTIONS) {
			throw new TransactionValidationException("Invalid anvil action sequence");
		}
		$index = $first->getFilterStringIndex();
		$strings = $request->getFilterStrings();
		$name = $strings === [] && ($index === 0 || $index === -1) ? "" : ($strings[$index] ?? null);
		if ($name === null || !mb_check_encoding($name, "UTF-8") || mb_strlen($name, "UTF-8") > 50 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
			throw new TransactionValidationException("Invalid anvil name");
		}

		$consumed = [];
		$transfers = [];
		foreach ($actions as $action) {
			if ($action instanceof CraftingConsumeInputStackRequestAction && $transfers === []) {
				$source = $action->getSource();
				$slot = UIInventorySlotOffset::ANVIL[$source->getSlotId()] ?? null;
				if ($action->getCount() < 1 || $slot === null || isset($consumed[$slot]) || $source->getContainerName()->getDynamicId() !== null
					|| $source->getContainerName()->getContainerId() !== ($slot === 0 ? UI::ANVIL_INPUT : UI::ANVIL_MATERIAL)) {
					throw new TransactionValidationException("Invalid anvil input");
				}
				$consumed[$slot] = $action;
				continue;
			}
			if (!$action instanceof TakeStackRequestAction && !$action instanceof PlaceStackRequestAction) {
				throw new TransactionValidationException("Invalid anvil action sequence");
			}
			$source = $action->getSource();
			$destination = $action->getDestination();
			// This server derives the virtual result. Cinnabar references it by the current request ID.
			if ($action->getCount() < 1 || $source->getStackId() !== $requestId || $source->getContainerName()->getContainerId() !== UI::CREATED_OUTPUT
				|| $source->getSlotId() !== UIInventorySlotOffset::CREATED_ITEM_OUTPUT || $source->getContainerName()->getDynamicId() !== null
				|| $destination->getContainerName()->getDynamicId() !== null) {
				throw new TransactionValidationException("Invalid anvil output");
			}
			$target = $destination->getContainerName()->getContainerId();
			if ($action instanceof TakeStackRequestAction) {
				if ($transfers !== [] || $target !== UI::CURSOR || $destination->getSlotId() !== 0 || $destination->getStackId() !== 0) {
					throw new TransactionValidationException("Invalid anvil cursor transfer");
				}
			} elseif (($transfers[0] ?? null) instanceof TakeStackRequestAction
				|| !in_array($target, [UI::INVENTORY, UI::HOTBAR, UI::COMBINED_HOTBAR_AND_INVENTORY], true)
				|| ($target === UI::HOTBAR && $destination->getSlotId() >= 9)) {
				throw new TransactionValidationException("Invalid anvil inventory transfer");
			}
			$transfers[] = $action;
		}

		if (!isset($consumed[0]) || $transfers === []) {
			throw new TransactionValidationException("Missing anvil input or output");
		}
		return new self($name, $consumed, $transfers);
	}
}
