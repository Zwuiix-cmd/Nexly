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

use LogicException;
use pocketmine\block\inventory\AnvilInventory;
use pocketmine\event\player\PlayerExperienceChangeEvent;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\transaction\action\InventoryAction;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\inventory\transaction\InventoryTransaction;
use pocketmine\inventory\transaction\TransactionCancelledException;
use pocketmine\inventory\transaction\TransactionValidationException;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use Throwable;
use function array_reverse;
use function count;
use function min;
use function spl_object_id;

final class AnvilTransaction extends InventoryTransaction
{
	private ?Item $originalMaterial = null;
	private int $levels = 0;
	private bool $creative = false;
	private bool $executing = false;

	/**
	 * Call validate() before reading the authoritative slot changes with getActions().
	 * The caller resolves the destinations and handles PocketMine's transaction exceptions for resync.
	 *
	 * @param list<array{Inventory, int, int}> $transfers Destination inventory, slot and amount of the calculated result
	 */
	public function __construct(
		Player $source,
		private readonly AnvilInventory $anvil,
		private readonly array $transfers,
		private readonly ?string $name = null,
		private readonly ?int $expectedStateId = null,
	) {
		parent::__construct($source);
	}

	public function addAction(InventoryAction $action) : void
	{
		throw new LogicException("Anvil actions are calculated from the server inventories");
	}

	public function validate() : void
	{
		if ($this->hasExecuted || $this->source->isSpectator() || $this->source->getCurrentWindow() !== $this->anvil) {
			throw new TransactionValidationException("The player's anvil is no longer available for this transaction");
		}
		// Inventory and XP event handlers may move the player or remove the
		// workstation between validation and the XP debit.
		if ($this->expectedStateId !== null) {
			$pos = $this->anvil->getHolder();
			if (!$pos->isValid() || $pos->getWorld() !== $this->source->getWorld() || $this->source->getPosition()->distanceSquared($pos) > 64
				|| $pos->getWorld()->getBlock($pos)->getStateId() !== $this->expectedStateId) {
				throw new TransactionValidationException("Anvil out of reach or replaced");
			}
		}
		$material = $this->anvil->getItem(AnvilInventory::SLOT_MATERIAL);
		if ($this->originalMaterial === null) {
			$this->prepare($material);
		}
		if (!$material->equalsExact($this->originalMaterial) || $this->creative !== !$this->source->hasFiniteResources()) {
			throw new TransactionValidationException("The anvil material or game mode changed");
		}
		if (!$this->creative && $this->source->getXpManager()->getXpLevel() < $this->levels) {
			throw new TransactionValidationException("Insufficient XP levels for the anvil operation");
		}
		foreach ($this->actions as $action) {
			$action->validate($this->source);
		}
	}

	private function prepare(Item $material) : void
	{
		$input = $this->anvil->getItem(AnvilInventory::SLOT_INPUT);
		if ($input->isNull() || $input->getCount() > $input->getMaxStackSize() ||
			$material->getCount() > $material->getMaxStackSize() || $input->getCount() > $this->anvil->getMaxStackSize() ||
			$material->getCount() > $this->anvil->getMaxStackSize()) {
			throw new TransactionValidationException("Invalid anvil input or material");
		}

		$creative = !$this->source->hasFiniteResources();
		$result = AnvilCalculator::calculate($input, $material, $this->name, $creative);
		if ($result === null || $result->output->isNull() || $result->materialCount < 0 ||
			$result->materialCount > $material->getCount()) {
			throw new TransactionValidationException("Requested anvil operation does not match the calculated result");
		}

		$destinationActions = $this->prepareDestinations($result->output);
		$this->originalMaterial = $material;
		$this->creative = $creative;
		$this->levels = $result->levels;
		parent::addAction(new SlotChangeAction($this->anvil, AnvilInventory::SLOT_INPUT, $input, VanillaItems::AIR()));
		if ($result->materialCount > 0) {
			$remaining = clone $material;
			$remaining->setCount($material->getCount() - $result->materialCount);
			parent::addAction(new SlotChangeAction($this->anvil, AnvilInventory::SLOT_MATERIAL, $material, $remaining));
		}
		foreach ($destinationActions as $action) {
			parent::addAction($action);
		}
	}

	/** @return list<SlotChangeAction> */
	private function prepareDestinations(Item $result) : array
	{
		$actions = [];
		$seen = [];
		$remaining = $result->getCount();
		foreach ($this->transfers as [$inventory, $slot, $count]) {
			$isCursor = $inventory === $this->source->getCursorInventory();
			if ((!$isCursor && $inventory !== $this->source->getInventory()) || ($isCursor && count($this->transfers) !== 1)
				|| !$inventory->slotExists($slot) || isset($seen[$slot]) || $count < 1 || $count > $remaining) {
				throw new TransactionValidationException("Invalid anvil output destination or quantity");
			}
			$before = $inventory->getItem($slot);
			if (!$before->isNull() && ($isCursor || !$before->canStackWith($result))) {
				throw new TransactionValidationException("Anvil output cannot merge with the destination item");
			}
			$capacity = min($inventory->getMaxStackSize(), $result->getMaxStackSize());
			if ($count > $capacity - $before->getCount()) {
				throw new TransactionValidationException("Anvil output would exceed the destination capacity");
			}
			$after = clone $result;
			$after->setCount($before->getCount() + $count);
			$actions[] = new SlotChangeAction($inventory, $slot, $before, $after);
			$seen[$slot] = true;
			$remaining -= $count;
		}
		if ($remaining !== 0) {
			throw new TransactionValidationException("Anvil output quantity does not match the calculated result");
		}

		return $actions;
	}

	public function execute() : void
	{
		if ($this->executing) {
			throw new TransactionValidationException("Anvil transaction is already executing");
		}

		$this->executing = true;
		try {
			$this->executeActions();
		} finally {
			$this->executing = false;
		}
	}

	private function executeActions() : void
	{
		$this->validate();
		if (!$this->callExecuteEvent()) {
			throw new TransactionCancelledException("Anvil inventory transaction cancelled");
		}
		foreach ($this->actions as $action) {
			if (!$action->onPreExecute($this->source)) {
				throw new TransactionCancelledException("Anvil inventory action cancelled");
			}
		}

		$this->validate();
		$xp = $this->creative ? null : $this->source->getXpManager();
		$level = $xp?->getXpLevel() ?? 0;
		$progress = $xp?->getXpProgress() ?? 0.0;
		$remainingLevel = $level - $this->levels;
		if ($xp !== null) {
			$event = new PlayerExperienceChangeEvent($this->source, $level, $progress, $remainingLevel, null);
			$event->call();
			if ($event->isCancelled() || $event->getNewLevel() !== $remainingLevel || $event->getNewProgress() !== null) {
				throw new TransactionCancelledException("Anvil XP debit cancelled or altered");
			}
			$this->validate();
			if ($xp->getXpLevel() !== $level || $xp->getXpProgress() !== $progress) {
				throw new TransactionValidationException("The player's XP changed before the anvil debit");
			}
		}

		// A slot listener can close the window. PocketMine would then evacuate
		// partly consumed inputs or a missing output. Publish all changes together.
		$listeners = [];
		foreach ($this->inventories as $inventory) {
			$listeners[spl_object_id($inventory)] = $inventory->getListeners()->toArray();
			$inventory->getListeners()->clear();
		}
		/** @var SlotChangeAction[] $applied */
		$applied = [];
		$published = false;
		try {
			try {
				foreach ($this->actions as $action) {
					// All validators ran before the first write. Do not invoke plugin
					// validators a second time with only some slots changed.
					if (!$action->getInventory()->getItem($action->getSlot())->equalsExact($action->getSourceItem())) {
						throw new TransactionValidationException("Anvil slot changed before commit");
					}
					$applied[] = $action;
					$action->execute($this->source);
				}
				if ($xp !== null) {
					if ($xp->getXpLevel() !== $level || $xp->getXpProgress() !== $progress) {
						throw new TransactionValidationException("The player's XP changed while applying the anvil actions");
					}
					$xp->setXpAndProgressNoEvent($remainingLevel, $progress);
				}
			} finally {
				foreach ($this->inventories as $inventory) {
					$inventory->getListeners()->add(...$listeners[spl_object_id($inventory)]);
				}
			}

			$published = true;
			foreach ($applied as $action) {
				if ($this->source->getCurrentWindow() !== $this->anvil) {
					break;
				}
				$inventory = $action->getInventory();
				foreach ($inventory->getListeners() as $listener) {
					$listener->onSlotChange($inventory, $action->getSlot(), $action->getSourceItem());
				}
			}
			if ($xp !== null && ($xp->getXpLevel() !== $remainingLevel || $xp->getXpProgress() !== $progress)) {
				throw new TransactionValidationException("The player's XP changed while publishing the anvil actions");
			}
		} catch (Throwable $failure) {
			if ($published && $this->source->getCurrentWindow() !== $this->anvil) {
				// Closing already moved the committed result. Restoring the inputs
				// into a detached window could duplicate or destroy those items.
				$this->hasExecuted = true;
				$this->source->getNetworkSession()->getInvManager()?->requestSyncAll();
				$this->source->getNetworkSession()->getLogger()->logException($failure);
				return;
			}
			if ($published && $xp !== null && $xp->getXpLevel() === $remainingLevel && $xp->getXpProgress() === $progress) {
				$xp->setXpAndProgressNoEvent($level, $progress);
			}
			foreach (array_reverse($applied) as $action) {
				try {
					$action->getInventory()->setItem($action->getSlot(), $action->getSourceItem());
				} catch (Throwable) {
					// A slot listener can throw after PocketMine has restored the item.
				}
			}
			throw new TransactionValidationException("Could not apply the anvil changes", 0, $failure);
		}

		$this->hasExecuted = true;
	}
}
