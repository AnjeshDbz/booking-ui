<?php

namespace App\Http\Controllers;

use App\Models\Studio;
use App\Models\StudioClosure;
use App\Models\StudioHour;
use App\Support\Audit;
use App\Support\StudioAvailability;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Admin only: Studios & Availability. */
class StudioSetupController extends Controller
{
    private const MAX_PHOTOS = 8;

    public function index(Request $request)
    {
        $studios = Studio::withCount(['bookings as upcoming_count' => fn ($q) => $q->active()->where('starts_at', '>=', now())])
            ->orderBy('sort')->orderBy('name')->get();
        $current = $request->filled('studio')
            ? Studio::with(['hours', 'closures' => fn ($q) => $q->where('ends_at', '>=', now())])->find($request->integer('studio'))
            : null;
        $current ??= $studios->isNotEmpty() ? Studio::with(['hours', 'closures' => fn ($q) => $q->where('ends_at', '>=', now())])->find($studios->first()->id) : null;

        return view('admin.studio.setup', compact('studios', 'current'));
    }

    public function store(Request $request)
    {
        $v = $request->validate(['name' => ['required', 'string', 'max:100', 'regex:/^[^<>\r\n]+$/u']]);
        $studio = Studio::create(['name' => $v['name'], 'durations' => [60, 120, 180, 240, 480], 'is_active' => false]);
        foreach ([1, 2, 3, 4, 5, 6] as $d) {
            StudioHour::create(['studio_id' => $studio->id, 'weekday' => $d, 'opens_at' => '09:00', 'closes_at' => '21:00']);
        }
        Audit::log('studio.created', ['studio' => $studio->id, 'name' => $studio->name]);

        return redirect()->route('admin.studios', ['studio' => $studio->id])->with('success', "“{$studio->name}” added. Fill in the details, then switch it on.");
    }

    public function update(Request $request, Studio $studio)
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:100', 'regex:/^[^<>\r\n]+$/u'],
            'description' => 'nullable|string|max:2000',
            'facilities' => 'nullable|string|max:2000',
            'hourly_rate' => 'required|numeric|min:0|max:1000000',
            'durations' => 'required|array|min:1',
            'durations.*' => ['integer', Rule::in(Studio::DURATION_CHOICES)],
            'buffer_minutes' => 'required|integer|between:0,240',
            'slot_interval' => 'required|integer|in:15,30,60',
            'min_notice_hours' => 'required|integer|between:0,720',
            'max_days_ahead' => 'required|integer|between:1,365',
            'is_active' => 'nullable|boolean',
            'sort' => 'nullable|integer|between:0,999',
            'hours' => 'array',
            'hours.*.open' => 'nullable|boolean',
            'hours.*.opens_at' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'hours.*.closes_at' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/'],
        ]);

        // Validate opening hours: close after open.
        $hours = [];
        foreach (StudioHour::DAYS as $day => $label) {
            $h = $v['hours'][$day] ?? [];
            if (empty($h['open'])) {
                continue;
            }
            $o = $h['opens_at'] ?? null;
            $c = ($h['closes_at'] ?? null) === '24:00' ? '23:59' : ($h['closes_at'] ?? null);
            if (!$o || !$c || $c <= $o) {
                return back()->withInput()->withErrors(["hours.$day" => "{$label}: closing time must be after opening time."]);
            }
            $hours[$day] = [$o, $c];
        }

        $studio->fill([
            'name' => $v['name'],
            'description' => $v['description'] ?? null,
            'facilities' => collect(preg_split('/\r\n|\r|\n/', (string) ($v['facilities'] ?? '')))->map(fn ($l) => trim(strip_tags($l)))->filter()->take(20)->values()->all(),
            'hourly_rate' => $v['hourly_rate'],
            'durations' => collect($v['durations'])->map(fn ($m) => (int) $m)->unique()->sort()->values()->all(),
            'buffer_minutes' => $v['buffer_minutes'],
            'slot_interval' => $v['slot_interval'],
            'min_notice_hours' => $v['min_notice_hours'],
            'max_days_ahead' => $v['max_days_ahead'],
            'is_active' => $request->boolean('is_active'),
            'sort' => $v['sort'] ?? 0,
        ])->save();

        StudioHour::where('studio_id', $studio->id)->delete();
        foreach ($hours as $day => [$o, $c]) {
            StudioHour::create(['studio_id' => $studio->id, 'weekday' => $day, 'opens_at' => $o, 'closes_at' => $c]);
        }

        Audit::log('studio.updated', ['studio' => $studio->id, 'fields' => array_keys($studio->getChanges()), 'open_days' => array_keys($hours)]);

        return back()->with('success', "“{$studio->name}” saved." . ($studio->is_active ? '' : ' It’s switched off, so guests can’t book it yet.'));
    }

    public function destroy(Studio $studio)
    {
        if ($studio->bookings()->exists()) {
            return back()->withErrors(['studio' => 'This studio has bookings, so it can’t be deleted. Switch it off instead.']);
        }
        Storage::disk('local')->deleteDirectory('studio-photos/' . $studio->id);
        $studio->delete();
        Audit::log('studio.deleted', ['studio' => $studio->id, 'name' => $studio->name]);

        return redirect()->route('admin.studios')->with('success', 'Studio deleted.');
    }

    /**
     * Photo upload. Only real JPG/PNG/WebP images (checked by content, not file name),
     * max 4 MB, saved outside public/ under a random name and served with a fixed type.
     */
    public function uploadPhotos(Request $request, Studio $studio)
    {
        $request->validate([
            'photos' => 'required|array|max:' . self::MAX_PHOTOS,
            'photos.*' => 'required|file|max:4096|mimetypes:image/jpeg,image/png,image/webp|dimensions:min_width=200,min_height=150,max_width=8000,max_height=8000',
        ], ['photos.*.mimetypes' => 'Photos must be JPG, PNG or WebP images.', 'photos.*.dimensions' => 'Photos must be between 200×150 and 8000×8000 pixels.']);

        $photos = $studio->photos ?: [];
        foreach ($request->file('photos') as $file) {
            if (count($photos) >= self::MAX_PHOTOS) {
                break;
            }
            $info = @getimagesize($file->getRealPath());
            $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
            if (!$ext) {
                continue; // not actually an image
            }
            $name = Str::lower(Str::random(24)) . '.' . $ext;
            Storage::disk('local')->putFileAs('studio-photos/' . $studio->id, $file, $name);
            $photos[] = $name;
        }
        $studio->forceFill(['photos' => array_values($photos)])->save();
        Audit::log('studio.photos_added', ['studio' => $studio->id, 'count' => count($photos)]);

        return back()->with('success', 'Photos uploaded.');
    }

    public function deletePhoto(Studio $studio, string $file)
    {
        $photos = $studio->photos ?: [];
        abort_unless(in_array($file, $photos, true), 404);
        Storage::disk('local')->delete('studio-photos/' . $studio->id . '/' . $file);
        $studio->forceFill(['photos' => array_values(array_diff($photos, [$file]))])->save();
        Audit::log('studio.photo_deleted', ['studio' => $studio->id]);

        return back()->with('success', 'Photo removed.');
    }

    public function storeClosure(Request $request, Studio $studio)
    {
        $v = $request->validate([
            'from_date' => 'required|date_format:Y-m-d',
            'to_date' => 'required|date_format:Y-m-d|after_or_equal:from_date',
            'all_day' => 'nullable|boolean',
            'from_time' => ['nullable', 'required_without:all_day', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'to_time' => ['nullable', 'required_without:all_day', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'reason' => ['nullable', 'string', 'max:150', 'regex:/^[^<>\r\n]*$/u'],
        ]);
        $tz = StudioAvailability::tz();
        $allDay = $request->boolean('all_day');
        $starts = Carbon::parse($v['from_date'] . ' ' . ($allDay ? '00:00' : $v['from_time']), $tz);
        $ends = $allDay ? Carbon::parse($v['to_date'], $tz)->endOfDay() : Carbon::parse($v['to_date'] . ' ' . $v['to_time'], $tz);
        if ($ends->lte($starts)) {
            return back()->withInput()->withErrors(['to_time' => 'The closure must end after it starts.']);
        }

        StudioClosure::create(['studio_id' => $studio->id, 'starts_at' => $starts->utc(), 'ends_at' => $ends->utc(), 'reason' => $v['reason'] ?? null]);
        Audit::log('studio.closure_added', ['studio' => $studio->id, 'from' => $starts->toIso8601String(), 'to' => $ends->toIso8601String()]);

        $clashes = $studio->bookings()->active()->where('starts_at', '<', $ends->copy()->utc())->where('ends_at', '>', $starts->copy()->utc())->count();

        return back()->with('success', 'Closure added.' . ($clashes ? " Note: {$clashes} existing booking(s) fall inside it. Review them in Studio Bookings." : ''));
    }

    public function deleteClosure(Studio $studio, StudioClosure $closure)
    {
        abort_unless($closure->studio_id === $studio->id, 404);
        $closure->delete();
        Audit::log('studio.closure_removed', ['studio' => $studio->id]);

        return back()->with('success', 'Closure removed.');
    }
}
