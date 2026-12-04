<?php

declare(strict_types=1);

namespace Britt\Form;

use pocketmine\form\Form;
use pocketmine\form\FormValidationException;
use pocketmine\player\Player;
use function array_is_list;
use function count;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;

/**
 * A form with labels, text inputs, toggles and dropdowns.
 */
final class CustomForm implements Form{

	private const TYPE_LABEL = "label";
	private const TYPE_INPUT = "input";
	private const TYPE_TOGGLE = "toggle";
	private const TYPE_DROPDOWN = "dropdown";

	/**
	 * @var mixed[][]
	 * @phpstan-var list<array<string, mixed>>
	 */
	private array $elements = [];
	/**
	 * Key, type and number of options (dropdowns only) of each element.
	 * @var mixed[][]
	 * @phpstan-var list<array{?string, string, int}>
	 */
	private array $fields = [];
	/** @phpstan-var (\Closure(Player) : void)|null */
	private ?\Closure $onClose = null;

	/**
	 * @phpstan-param \Closure(Player, CustomFormResponse) : void $onSubmit
	 */
	public function __construct(
		private readonly string $title,
		private readonly \Closure $onSubmit
	){}

	public function addLabel(string $text) : self{
		$this->elements[] = ["type" => self::TYPE_LABEL, "text" => $text];
		$this->fields[] = [null, self::TYPE_LABEL, 0];
		return $this;
	}

	public function addInput(string $key, string $text, string $placeholder = "", string $default = "") : self{
		$this->elements[] = ["type" => self::TYPE_INPUT, "text" => $text, "placeholder" => $placeholder, "default" => $default];
		$this->fields[] = [$key, self::TYPE_INPUT, 0];
		return $this;
	}

	public function addToggle(string $key, string $text, bool $default = false) : self{
		$this->elements[] = ["type" => self::TYPE_TOGGLE, "text" => $text, "default" => $default];
		$this->fields[] = [$key, self::TYPE_TOGGLE, 0];
		return $this;
	}

	/**
	 * @param string[] $options
	 * @phpstan-param list<string> $options
	 */
	public function addDropdown(string $key, string $text, array $options, int $default = 0) : self{
		$this->elements[] = ["type" => self::TYPE_DROPDOWN, "text" => $text, "options" => $options, "default" => $default];
		$this->fields[] = [$key, self::TYPE_DROPDOWN, count($options)];
		return $this;
	}

	/**
	 * @phpstan-param \Closure(Player) : void $onClose
	 */
	public function setOnClose(\Closure $onClose) : self{
		$this->onClose = $onClose;
		return $this;
	}

	/**
	 * @return mixed[]
	 */
	public function jsonSerialize() : array{
		return [
			"type" => "custom_form",
			"title" => $this->title,
			"content" => $this->elements
		];
	}

	public function handleResponse(Player $player, $data) : void{
		if($data === null){
			if($this->onClose !== null){
				($this->onClose)($player);
			}
			return;
		}
		if(!is_array($data) || !array_is_list($data)){
			throw new FormValidationException("Expected a list of values");
		}

		//most clients send null for labels, but tolerate clients that leave them out
		$fields = $this->fields;
		if(count($data) !== count($fields)){
			$fields = [];
			foreach($this->fields as $field){
				if($field[1] !== self::TYPE_LABEL){
					$fields[] = $field;
				}
			}
			if(count($data) !== count($fields)){
				throw new FormValidationException("Expected " . count($this->fields) . " values, got " . count($data));
			}
		}

		$values = [];
		foreach($fields as $index => $field){
			[$key, $type, $optionCount] = $field;
			$value = $data[$index];
			$valid = match($type){
				self::TYPE_LABEL => true,
				self::TYPE_INPUT => is_string($value),
				self::TYPE_TOGGLE => is_bool($value),
				self::TYPE_DROPDOWN => is_int($value) && $value >= 0 && $value < $optionCount,
				default => false
			};
			if(!$valid){
				throw new FormValidationException("Invalid value for element $index ($type)");
			}
			if($key !== null && (is_string($value) || is_bool($value) || is_int($value))){
				$values[$key] = $value;
			}
		}
		($this->onSubmit)($player, new CustomFormResponse($values));
	}
}
