<?php

namespace Database\Factories;

use BaconQrCode\Renderer\Color\ColorInterface;
use BaconQrCode\Renderer\Image\ImagickImageBackEnd;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Illuminate\Support\now;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Catalog>
 */
class CatalogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement(['code','qr','bluetooth','nfc']);
        $isGPSNeeded = fake()->boolean();
        $signUpCode = fake()->unique()->regexify($type ==='code'?'[A-Z0-9]{6}':'[A-Z0-9]{20}');

        $renderer = new ImageRenderer(
                    new RendererStyle(300,0),
                    new SvgImageBackEnd()
                );

        $writer = new Writer($renderer);
        $fileName = Str::uuid()->toString().'.svg';

        if ($type == "qr") {
            Storage::disk('public')->put($fileName,$writer->writeString($signUpCode));
        }

        return [
            'name' => fake()->sentence(fake()->numberBetween(1,3)),
            'lengthInMin' => fake()->numberBetween(5,30),
            'type' => $type,
            'isGPSNeeded' => $isGPSNeeded,
            'bluetooth_device_id' => null,
            'signUpCode' => $signUpCode,
            'latitude' => $isGPSNeeded? fake()->latitude() : null,
            'longitude' => $isGPSNeeded? fake()->longitude() : null,
            'qrFileName' => $type=="qr" ? $fileName : null
        ];
    }
}
