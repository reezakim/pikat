<?php

namespace Database\Factories;

use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Models\CatalogItem;
use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

class AssetFactory extends Factory
{
    public function definition(): array
    {
        return [
            'catalog_item_id' => CatalogItem::factory(),
            'location_id' => Location::factory(),
            'inventory_number' => fake()->unique()->bothify('TES-###-????'),
            'condition_status' => ConditionStatus::Good,
            'operational_status' => OperationalStatus::Ready,
        ];
    }
}
