<?php

namespace Database\Seeders;

use App\Models\BlogCategory;
use Illuminate\Database\Seeder;

class BlogCategoriesSeeder extends Seeder
{
    /**
     * Canonical blog categories tailored to Laptech Solutions' hardware & IT services catalog.
     */
    public const DEFAULT_CATEGORIES = [
        [
            'name' => 'Laptops & Workstations',
            'slug' => 'laptops-workstations',
            'description' => 'Business notebooks, ultrabooks, Ex-UK vs brand-new comparisons, and mobile workstation reviews.',
        ],
        [
            'name' => 'Servers & Data Center',
            'slug' => 'servers-data-center',
            'description' => 'Enterprise rack and tower servers, RAID storage, virtualization, and data center architecture.',
        ],
        [
            'name' => 'Networking & Connectivity',
            'slug' => 'networking-connectivity',
            'description' => 'Structured cabling, enterprise Wi-Fi, routers, switches, and fiber/LTE failover solutions.',
        ],
        [
            'name' => 'Audio & Peripherals',
            'slug' => 'audio-peripherals',
            'description' => 'Commercial Bluetooth speakers, external monitors, docking stations, keyboards, and office accessories.',
        ],
        [
            'name' => 'Hardware Buying Guides',
            'slug' => 'hardware-buying-guides',
            'description' => 'Procurement checklists, spec breakdowns, RAM/SSD upgrade guides, and total cost of ownership insights.',
        ],
        [
            'name' => 'Power & IT Maintenance',
            'slug' => 'power-it-maintenance',
            'description' => 'UPS backup systems, surge protection, hardware diagnostics, thermal care, and repair best practices.',
        ],
        [
            'name' => 'Infrastructure',
            'slug' => 'infrastructure',
            'description' => 'Cloud, hybrid IT architecture, and scalable office technology deployments in Kenya.',
        ],
        [
            'name' => 'Cybersecurity',
            'slug' => 'cybersecurity',
            'description' => 'Endpoint security, firewalls, backup strategies, and business data protection.',
        ],
    ];

    public function run(): void
    {
        foreach (self::DEFAULT_CATEGORIES as $item) {
            BlogCategory::updateOrCreate(
                ['slug' => $item['slug']],
                [
                    'name' => $item['name'],
                    'description' => $item['description'],
                ]
            );
        }
    }
}
