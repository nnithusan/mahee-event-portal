<?php
/**
 * Catalogue of the site's own service / promo images.
 *
 * Files live in assets/images/ - every image has a full-size version
 * (name.jpg) and a small twin (name-sm.jpg) used for thumbnails and
 * blurred backgrounds.
 *
 * Each image belongs to a "group" which maps to a category on the site:
 *   catering, transport, decor, tents, chairs, photobooth
 */
if (!function_exists('site_img_url')) {

    function site_img_url(string $file, bool $small = false): string {
        if ($small) {
            $file = preg_replace('/\.jpg$/', '-sm.jpg', $file);
        }
        return '/mahee-event-portal/assets/images/' . $file;
    }

    function site_images(): array {
        return [
            'catering-1' => ['key' => 'catering-1', 'file' => 'catering-1.jpg', 'title' => 'Catering Services & Live Station', 'group' => 'catering', 'ratio' => 1.5],
            'catering-2' => ['key' => 'catering-2', 'file' => 'catering-2.jpg', 'title' => 'Catering Services & Live Station', 'group' => 'catering', 'ratio' => 1.5],
            'catering-3' => ['key' => 'catering-3', 'file' => 'catering-3.jpg', 'title' => 'Catering Services & Live Station', 'group' => 'catering', 'ratio' => 1.5],
            'live-station' => ['key' => 'live-station', 'file' => 'live-station.jpg', 'title' => 'Live Station Catering', 'group' => 'catering', 'ratio' => 1.0],
            'juice-station-1' => ['key' => 'juice-station-1', 'file' => 'juice-station-1.jpg', 'title' => 'Live Juice & Food Station', 'group' => 'catering', 'ratio' => 1.5],
            'juice-station-2' => ['key' => 'juice-station-2', 'file' => 'juice-station-2.jpg', 'title' => 'Juice & Food Station', 'group' => 'catering', 'ratio' => 1.5],
            'transport-party' => ['key' => 'transport-party', 'file' => 'transport-party.jpg', 'title' => 'Party Transportation Services & Vehicle Rental', 'group' => 'transport', 'ratio' => 1.5],
            'outdoor-decor' => ['key' => 'outdoor-decor', 'file' => 'outdoor-decor.jpg', 'title' => 'Outdoor Decor', 'group' => 'decor', 'ratio' => 1.0],
            'indoor-party-rental' => ['key' => 'indoor-party-rental', 'file' => 'indoor-party-rental.jpg', 'title' => 'Indoor Party Decor Rental', 'group' => 'decor', 'ratio' => 1.0],
            'outdoor-party-rental' => ['key' => 'outdoor-party-rental', 'file' => 'outdoor-party-rental.jpg', 'title' => 'Outdoor Party Decor Rental', 'group' => 'decor', 'ratio' => 1.0],
            'home-party-rental' => ['key' => 'home-party-rental', 'file' => 'home-party-rental.jpg', 'title' => 'Home Party Decor Rental', 'group' => 'decor', 'ratio' => 1.0],
            'home-party-decor' => ['key' => 'home-party-decor', 'file' => 'home-party-decor.jpg', 'title' => 'Home Party Decor', 'group' => 'decor', 'ratio' => 1.0],
            'indoor-home-decor' => ['key' => 'indoor-home-decor', 'file' => 'indoor-home-decor.jpg', 'title' => 'Indoor Home Party Decor', 'group' => 'decor', 'ratio' => 1.0],
            'outdoor-home-party' => ['key' => 'outdoor-home-party', 'file' => 'outdoor-home-party.jpg', 'title' => 'Outdoor Home Party Decor', 'group' => 'decor', 'ratio' => 0.6667],
            'outdoor-party-1' => ['key' => 'outdoor-party-1', 'file' => 'outdoor-party-1.jpg', 'title' => 'Outdoor Party', 'group' => 'tents', 'ratio' => 1.0],
            'outdoor-party-2' => ['key' => 'outdoor-party-2', 'file' => 'outdoor-party-2.jpg', 'title' => 'Outdoor Party', 'group' => 'tents', 'ratio' => 0.6667],
            'chairs-for-party' => ['key' => 'chairs-for-party', 'file' => 'chairs-for-party.jpg', 'title' => 'Chairs for Party', 'group' => 'chairs', 'ratio' => 1.0],
            'party-chairs-decor' => ['key' => 'party-chairs-decor', 'file' => 'party-chairs-decor.jpg', 'title' => 'Party Chairs Decor', 'group' => 'chairs', 'ratio' => 0.6667],
            'telephone-booth' => ['key' => 'telephone-booth', 'file' => 'telephone-booth.jpg', 'title' => 'Telephone Booth Rental', 'group' => 'photobooth', 'ratio' => 0.6667],
            'photography-videography' => ['key' => 'photography-videography', 'file' => 'photography-videography.jpg', 'title' => 'Photography & Videography Services', 'group' => 'media', 'ratio' => 0.9139],
            'dj-mc' => ['key' => 'dj-mc', 'file' => 'dj-mc.jpg', 'title' => 'DJ & MC Services', 'group' => 'entertainment', 'ratio' => 0.9139],
        ];
    }

    /** Map a category name from the database to an image group. */
    function category_group(string $category_name): ?string {
        $map = [
            'catering'       => 'catering',
            'chairs'         => 'chairs',
            'decor'          => 'decor',
            'photo booth'    => 'photobooth',
            'tents'          => 'tents',
            'transportation' => 'transport',
        ];
        return $map[strtolower(trim($category_name))] ?? null;
    }

    function images_for_group(string $group): array {
        return array_values(array_filter(site_images(), function ($img) use ($group) {
            return $img['group'] === $group;
        }));
    }

    function images_for_category(string $category_name): array {
        $group = category_group($category_name);
        return $group ? images_for_group($group) : [];
    }

    function site_image(string $key): ?array {
        $all = site_images();
        return $all[$key] ?? null;
    }

    /**
     * A "poster box": the whole image is always visible (never cropped),
     * sitting on a blurred, darkened copy of itself that fills the frame.
     * Put it inside a positioned parent - it fills that parent.
     */
    function render_pbox(array $img, string $size = 'sm', bool $lazy = true): string {
        $alt  = htmlspecialchars($img['title'], ENT_QUOTES, 'UTF-8');
        $load = $lazy ? ' loading="lazy"' : '';
        return '<div class="pbox fill">'
             . '<img class="bg" src="' . site_img_url($img['file'], true) . '" alt="" aria-hidden="true"' . $load . '>'
             . '<img class="fg" src="' . site_img_url($img['file'], $size === 'sm') . '" alt="' . $alt . '"' . $load . '>'
             . '</div>';
    }
}
