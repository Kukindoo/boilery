<?php

namespace App\Dtos\AssemblyActions;

class AssemblyActionDto
{
    public function __construct(
        public string $name,
        public ?string $description,
    ) {}

    /** @return array{name: string, description: ?string} */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
        ];
    }
}
