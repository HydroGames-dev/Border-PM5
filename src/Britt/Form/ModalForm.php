<?php

declare(strict_types=1);

namespace Britt\Form;

use pocketmine\form\Form;
use pocketmine\form\FormValidationException;
use pocketmine\player\Player;
use function is_bool;
use function print_r;

/**
 * A yes/no question.
 */
final class ModalForm implements Form{

	/**
	 * @phpstan-param \Closure(Player, bool) : void $onChoose called with true for the first button, false for the second button or when closed
	 */
	public function __construct(
		private readonly string $title,
		private readonly string $content,
		private readonly string $yesText,
		private readonly string $noText,
		private readonly \Closure $onChoose
	){}

	/**
	 * @return mixed[]
	 */
	public function jsonSerialize() : array{
		return [
			"type" => "modal",
			"title" => $this->title,
			"content" => $this->content,
			"button1" => $this->yesText,
			"button2" => $this->noText
		];
	}

	public function handleResponse(Player $player, $data) : void{
		if($data !== null && !is_bool($data)){
			throw new FormValidationException("Expected a boolean, got " . print_r($data, true));
		}
		($this->onChoose)($player, $data === true);
	}
}
