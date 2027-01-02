<?php

namespace App\Platform\Modules;

/** What a module says about itself in its module.json. */
final readonly class ModuleManifest
{
    private const PRODUCTS = ['field', 'nursery', 'market', 'finance', 'control', 'shared'];

    /**
     * @param  list<string>  $needs  Keys of modules that must be on too
     * @param  class-string|null  $provider
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $description,
        public string $product,
        public string $icon,
        public array $needs,
        public bool $ready,
        public bool $onByDefault,
        public int $sprint,
        public int $order,
        public ?string $provider,
        public bool $isExtension,
        public string $path,
        /** Needs an installation of its own, without the modules for farms. */
        public bool $alone = false,
    ) {}

    public static function fromFile(string $file, bool $isExtension): self
    {
        $data = json_decode((string) file_get_contents($file), true);
        $where = basename(dirname($file));

        if (! is_array($data)) {
            throw new ModuleException("The file module.json of \"{$where}\" is not valid JSON.");
        }
        foreach (['key', 'name', 'description', 'product'] as $field) {
            if (! is_string($data[$field] ?? null) || $data[$field] === '') {
                throw new ModuleException("The module \"{$where}\" has no \"{$field}\" in module.json.");
            }
        }
        if (! preg_match('/^[a-z][a-z0-9-]{0,58}$/', $data['key'])) {
            throw new ModuleException("The key \"{$data['key']}\" may only have small letters, numbers and dashes.");
        }
        if (! in_array($data['product'], self::PRODUCTS, true)) {
            throw new ModuleException("The module \"{$data['key']}\" names an unknown product \"{$data['product']}\".");
        }

        return new self(
            key: $data['key'],
            name: $data['name'],
            description: $data['description'],
            product: $data['product'],
            icon: $data['icon'] ?? 'package',
            needs: array_values(array_filter($data['needs'] ?? [], 'is_string')),
            ready: (bool) ($data['ready'] ?? false),
            onByDefault: (bool) ($data['onByDefault'] ?? false),
            sprint: (int) ($data['sprint'] ?? 0),
            order: (int) ($data['order'] ?? 999),
            provider: $data['provider'] ?? null,
            isExtension: $isExtension,
            path: dirname($file),
            alone: (bool) ($data['alone'] ?? false),
        );
    }
}
