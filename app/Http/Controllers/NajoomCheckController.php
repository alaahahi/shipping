<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\SystemConfig;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Response;

class NajoomCheckController extends Controller
{
    private const DEFAULT_API_BASE  = 'https://shipinghalf.test/api';
    private const DEFAULT_API_TOKEN = '61ed0ccf3f10c2bd7839f62db51e27da7adf6d1d156f5ee6fe18e4f0ba0c6e23';

    private function apiBase(): string
    {
        SystemConfig::ensureNajoomApiColumns();
        $url = SystemConfig::query()->value('najoom_api_url');
        if ($url && trim($url) !== '') {
            // استخرج base إذا كان الرابط يحتوي على /vehicles
            return rtrim(preg_replace('#/vehicles.*$#i', '', trim($url)), '/');
        }
        return self::DEFAULT_API_BASE;
    }

    private function apiToken(): string
    {
        SystemConfig::ensureNajoomApiColumns();
        $token = SystemConfig::query()->value('najoom_api_token');
        return ($token && trim($token) !== '') ? trim($token) : self::DEFAULT_API_TOKEN;
    }

    private function httpClient()
    {
        return Http::withToken($this->apiToken())->withoutVerifying()->timeout(20);
    }

    public function check(Request $request, int $clientId)
    {
        $base = $this->apiBase();

        // جلب كل السيارات
        $vehiclesResp = $this->httpClient()->get("{$base}/vehicles");
        if (! $vehiclesResp->successful()) {
            return Response::json(['error' => 'فشل الاتصال بـ shipinghalf: ' . $vehiclesResp->status()], 502);
        }

        // جلب السيارات ذات موافقة الإطلاق
        $approvedResp = $this->httpClient()->get("{$base}/vehicles/release-approvals");
        $approvedVins = collect($approvedResp->successful() ? ($approvedResp->json()['vehicles'] ?? []) : [])
            ->filter(fn ($v) => ($v['vin'] ?? '') !== '')
            ->keyBy(fn ($v) => strtoupper(trim($v['vin'])));

        $vehicles = collect($vehiclesResp->json()['vehicles'] ?? []);

        $apiVehicles = $vehicles
            ->filter(fn ($v) => ($v['vin'] ?? '') !== '')
            ->keyBy(fn ($v) => strtoupper(trim($v['vin'])));

        $apiVinList = $apiVehicles->keys()->toArray();

        $dbCars = Car::whereIn('vin', $apiVinList)
            ->select(['id', 'vin', 'client_id'])
            ->with('client:id,name')
            ->get()
            ->keyBy(fn ($c) => strtoupper(trim($c->vin)));

        $missing     = [];
        $misassigned = [];
        $confirmed   = [];

        foreach ($apiVehicles as $vin => $v) {
            $dbCar = $dbCars[$vin] ?? null;
            $item = [
                'vin'            => $vin,
                'make'           => $v['make'] ?? '',
                'model'          => $v['model'] ?? '',
                'year'           => $v['year'] ?? '',
                'consignee_name' => $v['consignee_name'] ?? '',
                'status'         => $v['status'] ?? '',
            ];
            if (! $dbCar) {
                $missing[] = $item;
            } elseif ((int) $dbCar->client_id !== (int) $clientId) {
                $item['wrong_client'] = $dbCar->client?->name ?? "#{$dbCar->client_id}";
                $item['car_id']       = $dbCar->id;
                $misassigned[]        = $item;
            } elseif (isset($approvedVins[$vin])) {
                $approved = $approvedVins[$vin];
                $item['delivery_approved_at']   = $approved['delivery_approved_at'] ?? '';
                $item['delivery_approval_note'] = $approved['delivery_approval_note'] ?? '';
                $item['attachments']            = $approved['attachments'] ?? [];
                $confirmed[] = $item;
            }
            // السيارات المدخلة بدون موافقة إطلاق لا تظهر في أي قسم
        }

        return Response::json([
            'vehicles'    => array_values($missing),
            'misassigned' => array_values($misassigned),
            'confirmed'   => array_values($confirmed),
            'total'       => $vehicles->count(),
        ]);
    }

    public function search(Request $request)
    {
        $q = strtolower(trim($request->query('q', '')));

        $response = $this->httpClient()->get($this->apiBase() . '/vehicles');
        if (! $response->successful()) {
            return Response::json(['error' => 'فشل الاتصال بـ shipinghalf: ' . $response->status()], 502);
        }

        $vehicles = collect($response->json()['vehicles'] ?? [])
            ->filter(fn ($v) => ($v['vin'] ?? '') !== '');

        if ($q !== '') {
            $vehicles = $vehicles->filter(function ($v) use ($q) {
                return str_contains(strtolower($v['vin'] ?? ''), $q)
                    || str_contains(strtolower($v['make'] ?? ''), $q)
                    || str_contains(strtolower($v['model'] ?? ''), $q)
                    || str_contains(strtolower($v['consignee_name'] ?? ''), $q)
                    || str_contains(strtolower($v['trader_name'] ?? ''), $q);
            });
        }

        $vins = $vehicles->map(fn ($v) => strtoupper(trim($v['vin'])))->values()->toArray();

        $dbCars = Car::whereIn('vin', $vins)
            ->select(['id', 'vin', 'client_id'])
            ->with('client:id,name')
            ->get()
            ->keyBy(fn ($c) => strtoupper(trim($c->vin)));

        $results = $vehicles->take(50)->values()->map(function ($v) use ($dbCars) {
            $vin = strtoupper(trim($v['vin']));
            $dbCar = $dbCars[$vin] ?? null;
            return [
                'vin'            => $vin,
                'make'           => $v['make'] ?? '',
                'model'          => $v['model'] ?? '',
                'year'           => $v['year'] ?? '',
                'color'          => $v['color'] ?? '',
                'status'         => $v['status'] ?? '',
                'location'       => $v['location'] ?? '',
                'consignee_name' => $v['consignee_name'] ?? '',
                'trader_name'    => $v['trader_name'] ?? '',
                'in_db'          => $dbCar !== null,
                'car_id'         => $dbCar?->id,
                'client_id'      => $dbCar?->client_id,
                'client_name'    => $dbCar?->client?->name,
            ];
        });

        return Response::json(['results' => $results, 'total' => $vehicles->count()]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'client_id'      => 'required|integer|exists:users,id',
            'vin'            => 'required|string|max:50',
            'make'           => 'nullable|string|max:100',
            'model'          => 'nullable|string|max:100',
            'year'           => 'nullable|integer',
            'consignee_name' => 'nullable|string|max:255',
        ]);

        $ownerId = Auth::user()->owner_id;
        $vin = strtoupper(trim($request->vin));

        // منع التكرار
        if (Car::where('client_id', $request->client_id)->where('vin', $vin)->exists()) {
            return Response::json(['message' => 'السيارة موجودة مسبقاً'], 409);
        }

        $maxNo = (Car::max('no') ?? 0) + 1;
        $carType = trim(($request->make ?? '') . ' ' . ($request->model ?? ''));

        $car = Car::create([
            'no'                  => $maxNo,
            'vin'                 => $vin,
            'car_type'            => $carType ?: null,
            'year'                => $request->year,
            'note'                => $request->consignee_name ?? '',
            'client_id'           => $request->client_id,
            'owner_id'            => $ownerId,
            'date'                => Carbon::today()->toDateString(),
            'year_date'           => (int) Carbon::today()->year,
            'dinar'               => 0,
            'dolar_price'         => 0,
            'dolar_custom'        => 0,
            'checkout'            => 0,
            'shipping_dolar'      => 0,
            'coc_dolar'           => 0,
            'container_open'      => 0,
            'total'               => 0,
            'paid'                => 0,
            'profit'              => 0,
            'discount'            => 0,
            'expenses'            => 0,
            'results'             => 0,
            'car_price'           => 0,
            'direct_discount_base' => SystemConfig::directDiscountBase(),
        ]);

        return Response::json(['message' => 'تمت الإضافة', 'car_id' => $car->id]);
    }
}
