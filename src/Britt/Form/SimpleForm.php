<?php

declare(strict_types=1);

namespace Britt\Form;

use pocketmine\form\Form;
use pocketmine\form\FormValidationException;
use pocketmine\player\Player;
use function count;
use function print_r;
use function is_int;

/**
 * A menu with a list of buttons.
 */
final class SimpleForm implements Form{

	/**
	 * @var mixed[][]
	 * @phpstan-var list<array{text: string, image?: array{type: string, data: string}}>
	 */
	private array $buttons = [];
	/**
	 * @var \Closure[]
	 * @phpstan-var list<(\Closure(Player) : void)|null>
	 */
	private array $handlers = [];
	/** @phpstan-var (\Closure(Player) : void)|null */
	private ?\Closure $onClose = null;

	public function __construct(
		private readonly string $title,
		private readonly string $content = ""
	){}

	/**
	 * @param string|null $image a texture path like "textures/ui/World", or null for no image
	 * @phpstan-param (\Closure(Player) : void)|null $onClick
	 */
	public function addButton(string $text, ?string $image = null, ?\Closure $onClick = null) : self{
		$button = ["text" => $text];
		if($image !== null){
			$button["image"] = ["type" => "path", "data" => $image];
		}
		$this->buttons[] = $button;
		$this->handlers[] = $onClick;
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
			"type" => "form",
			"title" => $this->title,
			"content" => $this->content,
			"buttons" => $this->buttons
		];
	}

	public function handleResponse(Player $player, $data) : void{
		if($data === null){
			if($this->onClose !== null){
				($this->onClose)($player);
			}
			return;
		}
		if(!is_int($data) || $data < 0 || $data >= count($this->buttons)){
			throw new FormValidationException("Expected a button index, got " . print_r($data, true));
		}
		$handler = $this->handlers[$data];
		if($handler !== null){
			$handler($player);
		}
	}
}
