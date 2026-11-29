<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            'DEMO-001' => ['Teclado mecánico', '79.90', true],
            'DEMO-002' => ['Mouse inalámbrico', '29.50', true],
            'DEMO-003' => ['Auriculares con cable', '39.00', false],
            'DEMO-004' => ['Teclado compacto', '49.90', true],
            'DEMO-005' => ['Mouse ergonómico', '45.00', true],
            'DEMO-006' => ['Mousepad XL', '16.90', true],
            'DEMO-007' => ['Auriculares Bluetooth', '64.90', true],
            'DEMO-008' => ['Micrófono USB', '54.50', true],
            'DEMO-009' => ['Cámara web Full HD', '47.00', true],
            'DEMO-010' => ['Soporte para laptop', '27.90', true],
            'DEMO-011' => ['Hub USB-C de 4 puertos', '34.90', true],
            'DEMO-012' => ['Adaptador USB-C a HDMI', '19.90', true],
            'DEMO-013' => ['Cable HDMI de 2 m', '11.50', true],
            'DEMO-014' => ['Cable USB-C de 1 m', '8.90', true],
            'DEMO-015' => ['Cargador USB-C de 65 W', '38.50', true],
            'DEMO-016' => ['Adaptador Mini DisplayPort a HDMI', '14.90', false],
            'DEMO-017' => ['Batería portátil de 10.000 mAh', '32.90', true],
            'DEMO-018' => ['Batería portátil de 20.000 mAh', '49.00', true],
            'DEMO-019' => ['Cable Ethernet de 3 m', '7.50', true],
            'DEMO-020' => ['Switch de red de 5 puertos', '24.90', true],
            'DEMO-021' => ['Router Wi-Fi 6', '89.90', true],
            'DEMO-022' => ['Repetidor Wi-Fi', '34.50', true],
            'DEMO-023' => ['Adaptador Wi-Fi USB', '18.90', true],
            'DEMO-024' => ['Adaptador Bluetooth USB', '12.50', true],
            'DEMO-025' => ['Memoria USB de 64 GB', '12.90', true],
            'DEMO-026' => ['Memoria USB de 128 GB', '19.50', true],
            'DEMO-027' => ['Tarjeta microSD de 128 GB', '23.90', true],
            'DEMO-028' => ['Lector de tarjetas SD USB 2.0', '9.00', false],
            'DEMO-029' => ['SSD externo de 500 GB', '69.00', true],
            'DEMO-030' => ['SSD externo de 1 TB', '109.90', true],
            'DEMO-031' => ['Gabinete USB-C para SSD', '25.00', true],
            'DEMO-032' => ['Alfombrilla para escritorio', '21.90', true],
            'DEMO-033' => ['Lámpara LED de escritorio', '29.90', true],
            'DEMO-034' => ['Brazo para monitor', '59.00', true],
            'DEMO-035' => ['Monitor Full HD de 24 pulgadas', '139.90', true],
            'DEMO-036' => ['Monitor QHD de 27 pulgadas', '229.90', true],
            'DEMO-037' => ['Parlantes USB', '24.90', true],
            'DEMO-038' => ['Barra de sonido compacta', '44.90', true],
            'DEMO-039' => ['Control inalámbrico', '54.90', true],
            'DEMO-040' => ['Control con cable', '27.50', true],
            'DEMO-041' => ['Funda para laptop de 14 pulgadas', '18.00', true],
            'DEMO-042' => ['Funda para laptop de 17 pulgadas', '22.90', false],
            'DEMO-043' => ['Mochila para laptop', '39.90', true],
            'DEMO-044' => ['Organizador de cables', '7.90', true],
            'DEMO-045' => ['Regleta de 6 tomas', '17.50', true],
            'DEMO-046' => ['Protector contra sobretensiones', '26.90', true],
            'DEMO-047' => ['Cargador inalámbrico', '22.50', true],
            'DEMO-048' => ['Soporte ajustable para celular', '13.50', true],
            'DEMO-049' => ['Trípode de escritorio', '15.90', true],
            'DEMO-050' => ['Luz LED para videollamadas', '24.90', true],
            'DEMO-051' => ['Kit de limpieza de pantallas', '9.50', true],
            'DEMO-052' => ['Adaptador VGA a HDMI', '16.50', false],
            'DEMO-053' => ['Base refrigerante para laptop', '31.90', true],
            'DEMO-054' => ['Estación de acoplamiento USB-C', '84.90', true],
            'DEMO-055' => ['Cargador USB-C de 100 W', '55.00', true],
        ];

        $products = [];

        foreach ($catalog as $sku => [$name, $price, $isActive]) {
            $products[] = [
                'sku' => $sku,
                'name' => $name,
                'price' => $price,
                'is_active' => $isActive,
            ];
        }

        Product::query()->upsert($products, uniqueBy: ['sku'], update: ['name', 'price', 'is_active']);
    }
}
