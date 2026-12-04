<?php

namespace App\Http\Controllers;

use App\Models\LoyaltySetting;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Tier;
use App\Models\Voucher;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

class HomeController extends Controller
{

    public function __invoke(Request $request): RedirectResponse|View
    {
        if ($staff = $request->user('web')) {
            return redirect()->route($staff->role->homeRoute());
        }

        return view('home', [...$this->landingData(), 'galleryPhotos' => $this->galleryPhotos()]);
    }

    public function guide(): View
    {
        return view('landing', $this->landingData());
    }

    /**
     * Photos dropped into public/asset/galeri, sorted by file name, with the hero photo as fallback.
     *
     * @return list<array{url: string, alt: string}>
     */
    private function galleryPhotos(): array
    {
        $directory = public_path('asset/galeri');

        $photos = collect(File::isDirectory($directory) ? File::files($directory) : [])
            ->filter(fn (SplFileInfo $file): bool => in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp', 'avif'], true))
            ->sortBy(fn (SplFileInfo $file): string => $file->getFilename(), SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (SplFileInfo $file): array => [
                'url' => asset('asset/galeri/'.rawurlencode($file->getFilename())),
                'alt' => 'Suasana Soho Coffee & Eatery: '.str($file->getFilenameWithoutExtension())->replace(['-', '_'], ' ')->squish(),
            ])
            ->values()
            ->all();

        return $photos ?: [['url' => asset('asset/Landing Page.jpeg'), 'alt' => 'Soho Coffee & Eatery Coffee Time']];
    }

    /**
     * @return array<string, mixed>
     */
    private function landingData(): array
    {
        $categories = MenuCategory::query()
            ->ordered()
            ->whereHas('items', fn (Builder $query) => $query->where('is_available', true))
            ->with(['items' => fn ($query) => $query->where('is_available', true)->orderBy('name')])
            ->get();

        return [
            'settings' => LoyaltySetting::current(),
            'tiers' => Tier::query()->ascending()->get(),
            'vouchers' => Voucher::query()->openForClaims()->with('menuItem')->orderBy('points_cost')->get(),
            'categories' => $categories,
            'menuItems' => $categories->flatMap(fn (MenuCategory $category) => $category->items->map(fn (MenuItem $item): array => [
                'id' => $item->id,
                'category_id' => $category->id,
                'category_name' => $category->name,
                'name' => $item->name,
                'price' => $item->price,
                'image_url' => $item->image_url,
            ]))->values(),
            'isMember' => auth('customer')->check(),
        ];
    }
}
