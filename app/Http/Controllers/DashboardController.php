<?php

namespace App\Http\Controllers;
use App\Http\Controllers\AccountingController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use App\Models\Info;
use App\Models\User;
use App\Models\Car;
use App\Models\CarTag;
use App\Models\ExitCar;
use App\Models\Contract;
use App\Models\Wallet;
use App\Models\UserType;
use App\Models\ExpensesType;
use Illuminate\Support\Facades\DB;
use App\Models\Transactions;
use App\Models\Expenses;
use App\Models\CarExpenses;
use App\Helpers\UploadHelper;
use App\Exports\Exportcar;
use Carbon\Carbon;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\SystemConfig;
use App\Services\AccountingCacheService;
use App\Services\CashBoxLedgerService;
use App\Services\CarExpenseBreakdownService;
use App\Services\ExchangeRateService;
use App\Services\WeatherService;
use App\Services\WhatsAppQueueService;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    protected $accountingController;    
    protected $url;
    protected $accounting;
    protected $currentDate;
    
    public function __construct(AccountingController $accountingController,AccountingCacheService $accounting)
    {
    $this->accountingController = $accountingController;
    $this->url = env('FRONTEND_URL');
    $this->accounting = $accounting;
     $this->currentDate = Carbon::now()->format('Y-m-d');

    }

    private function parseTagInputs($rawTags): array
    {
        if (!is_array($rawTags)) {
            return [];
        }

        $parsed = [];
        foreach ($rawTags as $tag) {
            if (is_array($tag)) {
                if (isset($tag['id'])) {
                    $id = (int) $tag['id'];
                    if ($id > 0) {
                        $parsed[] = ['id' => $id];
                    }
                    continue;
                }
                if (isset($tag['name'])) {
                    $name = trim((string) $tag['name']);
                    if ($name !== '') {
                        $parsed[] = ['name' => $name];
                    }
                }
                continue;
            }

            if (is_numeric($tag)) {
                $id = (int) $tag;
                if ($id > 0) {
                    $parsed[] = ['id' => $id];
                }
                continue;
            }

            $name = trim((string) $tag);
            if ($name !== '') {
                $parsed[] = ['name' => $name];
            }
        }

        return collect($parsed)->unique(function ($item) {
            return isset($item['id']) ? 'id:' . $item['id'] : 'name:' . mb_strtolower($item['name']);
        })->values()->all();
    }

    private function resolveTagIdsForOwner(array $parsedTags, int $ownerId): array
    {
        $tagIds = [];

        foreach ($parsedTags as $item) {
            if (isset($item['id'])) {
                $tag = CarTag::where('id', $item['id'])->where('owner_id', $ownerId)->first();
                if ($tag) {
                    $tagIds[] = $tag->id;
                }
                continue;
            }

            if (isset($item['name'])) {
                $tag = CarTag::firstOrCreate(
                    ['owner_id' => $ownerId, 'name' => trim($item['name'])],
                    ['owner_id' => $ownerId, 'name' => trim($item['name'])]
                );
                $tagIds[] = $tag->id;
            }
        }

        return array_values(array_unique($tagIds));
    }

    private function syncCarTags(Car $car, $rawTags, int $ownerId): void
    {
        $parsedTags = $this->parseTagInputs($rawTags);
        $tagIds = $this->resolveTagIdsForOwner($parsedTags, $ownerId);
        $car->tags()->sync($tagIds);
    }
     
    public function __invoke(Request $request)
    {
        $results = null;
        $config=SystemConfig::first();
        $apiKey =$config->api_key;
        return Inertia::render('dashboard', ['apiKey'=>$apiKey]);   
    }
    public function refreshCache()
    {
         $this->accounting->refreshIfNeeded();

        return response()->json(['message' => 'تم تحديث الكاش بنجاح']);
    }

    /**
     * Cached weather for the dashboard clock card (Open-Meteo, TTL 1h).
     */
    public function weather(WeatherService $weather)
    {
        return response()->json([
            'data' => $weather->currentTemperature(),
        ]);
    }

    /**
     * Cached USD↔IQD and CAD↔USD exchange rates for the dashboard card.
     */
    public function exchangeRates(Request $request, ExchangeRateService $rates)
    {
        return response()->json([
            'data' => $rates->usdIqdRates($request->boolean('refresh')),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function index(Request $request)
    { 
         $this->accounting->loadAccounts(Auth::user()->owner_id);
        $config=SystemConfig::first();
        $apiKey =$config->api_key;

        $showBrokerage = filter_var(config('car_contract.show_brokerage', false), FILTER_VALIDATE_BOOLEAN);
        return Inertia::render('Dashboard', ['apiKey'=>$apiKey, 'showBrokerage'=>$showBrokerage]);   
    }
    public function purchases(Request $request)
    {
        $this->accounting->loadAccounts(Auth::user()->owner_id);
        $owner_id=Auth::user()->owner_id;
        $client = User::where('type_id', $this->accounting->userClient())
        ->where('owner_id', $owner_id)
        ->select(['id', 'name', 'phone'])
        ->get()
        ->map(function ($user) {
            $user->name = "{$user->name}  {$user->phone}";
            return $user;
        });
    
        // الحصول على SystemConfig أو إنشاء واحد جديد إذا لم يكن موجوداً
        $systemConfig = SystemConfig::first();
        if (!$systemConfig) {
            $systemConfig = SystemConfig::create([
                'first_title_ar' => '',
                'first_title_kr' => '',
                'second_title_ar' => '',
                'second_title_kr' => '',
                'third_title_ar' => '',
                'third_title_kr' => '',
                'default_price_s' => [],
                'default_price_p' => [],
                'usd_to_aed_rate' => 3.67,
                'usd_to_dinar_rate' => 144000,
            ]);
        }
        
        return Inertia::render('purchases', [
            'client'=>$client,
            'config'=>$systemConfig->default_price_p ?? [],
            'systemConfig'=>$systemConfig
        ]);   
    }
    public function sales(Request $request)
    {
        $this->accounting->loadAccounts(Auth::user()->owner_id);
        $owner_id=Auth::user()->owner_id;
        $client = User::where('type_id', $this->accounting->userClient())
        ->where('owner_id', $owner_id)
        ->select(['id', 'name', 'phone'])
        ->get()
        ->map(function ($user) {
            $user->name = "{$user->name}  {$user->phone}";
            return $user;
        });
        
        // الحصول على SystemConfig أو إنشاء واحد جديد إذا لم يكن موجوداً
        $systemConfig = SystemConfig::first();
        if (!$systemConfig) {
            $systemConfig = SystemConfig::create([
                'first_title_ar' => '',
                'first_title_kr' => '',
                'second_title_ar' => '',
                'second_title_kr' => '',
                'third_title_ar' => '',
                'third_title_kr' => '',
                'default_price_s' => [],
                'default_price_p' => [],
                'usd_to_aed_rate' => 3.6725,
                'usd_to_dinar_rate' => 150.00,
            ]);
        }

        return Inertia::render('Sales', [
            'client'=>$client,
            'config'=>$systemConfig->default_price_s ?? [],
            'systemConfig'=>$systemConfig
        ]);   
    }
    public function totalInfo(Request $request)
    {
        try {
            $owner_id=Auth::user()->owner_id;
            $this->accounting->loadAccounts($owner_id);
            $from =  $_GET['from'] ?? Carbon::now()->format('Y-m-d');
            $to =$_GET['to'] ?? Carbon::now()->format('Y-m-d');
            $mainBox = $this->accounting->mainBox();
            $mainBoxId = $mainBox->wallet->id ?? null;
            $ledger = app(CashBoxLedgerService::class);
            if ($mainBox && $mainBox->wallet) {
                // مزامنة كاش الصندوق من الدفتر عند وجود انحراف — دون المساس بباقي الحسابات
                $ledger->alignWalletCacheIfMainBox($mainBox);
                $mainBox->load('wallet');
            }

            $transactionIn = (int) Transactions::where('wallet_id', $mainBoxId)
        ->where('currency', '$')
        ->whereIn('type', ['in', 'inUserBox'])
        ->sum('amount');

        $transactionOut =(int) Transactions::where('wallet_id', $mainBoxId)
        ->where('currency', '$')
        ->whereIn('type', ['out', 'debt', 'outUserBox'])
        ->sum('amount');

        // Aggregate in SQL instead of hydrating every Car model into PHP memory.
        $carTotals = Car::query()
            ->where('owner_id', $owner_id)
            ->selectRaw('COUNT(*) as all_cars')
            ->selectRaw('COALESCE(SUM(total), 0) as sum_total')
            ->selectRaw('COALESCE(SUM(total_s), 0) as sum_total_s')
            ->selectRaw('COALESCE(SUM(paid), 0) + COALESCE(SUM(discount), 0) as sum_paid')
            ->selectRaw('COALESCE(SUM(CASE WHEN results = 2 THEN profit ELSE 0 END), 0) as sum_profit')
            ->first();

        $sumTotal = (float) ($carTotals->sum_total ?? 0);
        $sumTotalS = (float) ($carTotals->sum_total_s ?? 0);
        $sumPaid = (float) ($carTotals->sum_paid ?? 0);
        $sumProfit = (float) ($carTotals->sum_profit ?? 0);
        $allCars = (int) ($carTotals->all_cars ?? 0);
        $sumDebit = Wallet::query()
            ->whereIn('user_id', User::query()
                ->select('id')
                ->where('type_id', $this->accounting->userClient())
                ->where('owner_id', $owner_id))
            ->sum('balance');

         $transactionsTodayDollar = Transactions::where('wallet_id', $mainBoxId)
        ->where('currency', '$')
        ->when($from && $to, function ($q) use ($from, $to) {
            $q->whereBetween('created', [$from, $to]);
        });

          $transactionsTodayDinar = Transactions::where('wallet_id', $mainBoxId)
        ->where('currency', 'IQD')
        ->when($from && $to, function ($q) use ($from, $to) {
            $q->whereBetween('created', [$from, $to]);
        });


        $transactionInTodayDollar = (int) $transactionsTodayDollar->clone()
            ->whereIn('type', ['in', 'inUserBox'])
            ->sum('amount');

        $transactionOutTodayDollar = (int) $transactionsTodayDollar->clone()
            ->whereIn('type', ['out', 'debt', 'outUserBox'])
            ->sum('amount');

        $transactionInTodayDinar = (int) $transactionsTodayDinar->clone()
            ->whereIn('type', ['in', 'inUserBox'])
            ->sum('amount');

        $transactionOutTodayDinar = (int) $transactionsTodayDinar->clone()
            ->whereIn('type', ['out', 'debt', 'outUserBox'])
            ->sum('amount');

        $ledgerDollar = $mainBoxId ? $ledger->ledgerBalance((int) $mainBoxId, '$') : 0;
        $ledgerDinar = $mainBoxId ? $ledger->ledgerBalance((int) $mainBoxId, 'IQD') : 0;
        
        $data = [
        'mainAccount'=>0,
        
        'howler'=>$this->accounting->howler()->wallet->balance??0,
        'shippingCoc'=>$this->accounting->shippingCoc()->wallet->balance??0,
        'border'=>$this->accounting->border()->wallet->balance??0,
        'iran'=>$this->accounting->iran()->wallet->balance??0,
        'dubai'=>$this->accounting->dubai()->wallet->balance??0,
        'sumTotal'=>$sumTotal,
        'sumPaid'=>$sumPaid,
        'sumDebit'=>$sumDebit,
        'sumProfit'=>$sumProfit,
        'allCars'=>$allCars,
        'purchasesCost'=>$sumTotalS??0,
        'clientPaid'=>$sumPaid??0,
        'clientDebit'=>$sumDebit ?? 0,
        // مصدر الحقيقة: دفتر القيود (مجموع transactions)
        'mainBoxDollar'=>$ledgerDollar,
        'mainBoxDinar' =>$ledgerDinar,
        'mainBoxDollarNew'=>$ledgerDollar,
        'transactionInTodayDollar' => $transactionInTodayDollar,
        'transactionOutTodayDollar' => $transactionOutTodayDollar,
        'transactionInTodayDinar' => $transactionInTodayDinar,
        'transactionOutTodayDinar' => $transactionOutTodayDinar,

        
        ];
            return response()->json(['data'=>$data]);
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_contains($e->getMessage(), 'no such table')) {
                return response()->json(['data' => [
                    'mainAccount' => 0, 'howler' => 0, 'shippingCoc' => 0, 'border' => 0, 'iran' => 0, 'dubai' => 0,
                    'sumTotal' => 0, 'sumPaid' => 0, 'sumDebit' => 0, 'sumProfit' => 0, 'allCars' => 0,
                    'purchasesCost' => 0, 'clientPaid' => 0, 'clientDebit' => 0, 'mainBoxDollar' => 0, 'mainBoxDinar' => 0,
                    'mainBoxDollarNew' => 0, 'transactionInTodayDollar' => 0, 'transactionOutTodayDollar' => 0,
                    'transactionInTodayDinar' => 0, 'transactionOutTodayDinar' => 0,
                ]]);
            }
            throw $e;
        }
    }
    public function client(Request $request)
    {
        $owner_id=Auth::user()->owner_id;
         $client = User::where('type_id', $this->accounting->userClient())->where('owner_id',$owner_id)->with('wallet')->paginate(10);
        return response()->json($client); 
    }
    public function getcount(Request $request)
    {
        $owner_id=Auth::user()->owner_id;
        $profile=  Car::all()->where('owner_id',$owner_id);
        $start = $request->get('start');
        $end = $request->get('end');
        if($start && $end ){
            $countComp =Car::whereBetween('created_at', [$start, $end])->where('user_accepted','!=',null)->count();
        }
        else{
            $countComp =Car::where('user_accepted','!=',null)->count();  
        }
        return response()->json($countComp); 
    }
    public function addCar(Request $request)
    {
        $owner_id=Auth::user()->owner_id;
        $car_id=$request->id??0;
        $maxNo = Car::max('no');
        if($car_id){
            $no = $request->no;
        }else{
            $no = $maxNo + 1;
        }
        $images=[];
        $paid_amount = $request->paid_amount??0;
        $purchase_price =$request->purchase_price;
        $debt_price =$purchase_price - $paid_amount;
        if($request->image ){
            foreach ($request->image as $image) {
                $imageName = $image->getClientOriginalName().$no;
                $filename = pathinfo($imageName, PATHINFO_FILENAME);
                $imagePath = UploadHelper::upload('image', $image, $filename, 'storage/car');
                $images[] = $imagePath;
            }    
        }

        if(!$car_id){
        $car=Car::create([
            'company_id' =>$request->company_id,
            'name_id'=> $request->name_id,
            'model_id'=> $request->model_id,
            'color_id'=> $request->color_id,
            'pin'=> $request->pin,
            'purchase_data'=> $request->purchase_data,
            'purchase_price'=> $purchase_price,
            'paid_amount'=> $paid_amount,
            'note'=> $request->note??'',
            'image'=>$images ? json_encode($images):"",
            'user_id'=> $request->user_id??0,
            'no'=>$no,
            'owner_id'=>$owner_id,
            'direct_discount_base' => SystemConfig::directDiscountBase(),
             ]);
             if($paid_amount){
                $desc=trans('text.payCar').' '.$purchase_price.trans('text.payDone').$paid_amount;
             
                $this->accountingController->increaseWallet($paid_amount, $desc,$this->accounting->outAccount()->id,$car->id,'App\Models\Car' );
                $this->accountingController->increaseWallet($paid_amount, $desc,$this->accounting->outSupplier()->id,$car->id,'App\Models\Car');
                if($debt_price){
                   $this->accountingController->increaseWallet($debt_price, $desc,$this->accounting->debtSupplier->id,$car->id,'App\Models\Car');
                }
             }
 
        }else{
            $car=Car::find($car_id);
            $purchase_price_old=$car->purchase_price;
            if($purchase_price > $purchase_price_old){
                $purchase_price_new = $purchase_price - $purchase_price_old;
                $desc=trans('text.editCar').' '.trans('text.from').$purchase_price_old.trans('text.to').$purchase_price;
                $this->accountingController->increaseWallet($purchase_price_new, $desc,$this->accounting->outAccount()->id,$car->id,'App\Models\Car' );
                $this->accountingController->decreaseWallet($purchase_price_new, $desc,$this->accounting->inAccount()->id,$car->id,'App\Models\Car');
                $this->accountingController->increaseWallet($purchase_price_new, $desc,$this->accounting->outSupplier()->id,$car->id,'App\Models\Car');
                $this->accountingController->increaseWallet($purchase_price_new, $desc,$this->accounting->debtSupplier()->id,$car->id,'App\Models\Car');
            }
            if($purchase_price < $purchase_price_old){
                $purchase_price_new =$purchase_price_old - $purchase_price;
                $desc=trans('text.editCar').' '.trans('text.from').$purchase_price_old.trans('text.to').$purchase_price;
                $this->accountingController->decreaseWallet($purchase_price_new, $desc,$this->accounting->outAccount()->id,$car->id,'App\Models\Car' );
                $this->accountingController->increaseWallet($purchase_price_new, $desc,$this->accounting->inAccount()->id,$car->id,'App\Models\Car');
                $this->accountingController->decreaseWallet($purchase_price_new, $desc,$this->accounting->outSupplier()->id,$car->id,'App\Models\Car');
                $this->accountingController->decreaseWallet($purchase_price_new, $desc,$this->accounting->debtSupplier()->id,$car->id,'App\Models\Car');

            }
            $car->update([
                'company_id' =>$request->company_id,
                'name_id'=> $request->name_id,
                'model_id'=> $request->model_id,
                'color_id'=> $request->color_id,
                'pin'=> $request->pin,
                'purchase_data'=> $request->purchase_data,
                'purchase_price'=> $purchase_price,
                'paid_amount'=> $paid_amount,
                'note'=> $request->note??'',
                'image'=>$images ? json_encode($images):"",
                'no'=>$no
                 ]);
        }

        return Response::json('ok', 200);    
    }
    public function addCars(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $year_date = 2026;
        $client_id = $request->client_id;
        $maxNo = Car::max('no') ?? 0;
        $results = 0;
        $checkout = $request->checkout ?? 0;
        $shipping_dolar = $request->shipping_dolar ?? 0;
        $coc_dolar = $request->coc_dolar ?? 0;
        $container_open = $request->container_open ?? 0;
        $dinar = $request->dinar ?? 0;
        // keep the original exchange rate as entered (e.g., 140000)
        $dolar_price_input = $request->dolar_price ?? 1;
        $expenses = $request->expenses ?? 0;
        $land_shipping = $request->land_shipping ?? 0;
        $land_shipping_dinar = $request->land_shipping_dinar ?? 0;

        // use a calculated rate for math (divide by 100 only for calculations)
        $calc_rate = $dolar_price_input;
        if ($calc_rate == 0) {
            $calc_rate = 1;
        } elseif ($calc_rate > 9999) {
            $calc_rate = $calc_rate / 100;
        }

        $carsPayload = collect($request->get('cars', []))
            ->map(function ($car) {
                return [
                    'vin' => isset($car['vin']) ? trim($car['vin']) : null,
                    'car_number' => isset($car['car_number']) && $car['car_number'] !== null
                        ? trim($car['car_number'])
                        : null,
                    'year' => isset($car['year']) && $car['year'] !== ''
                        ? (int) $car['year']
                        : null,
                    'car_type' => isset($car['car_type']) && $car['car_type'] !== null
                        ? trim($car['car_type'])
                        : null,
                    'car_color' => isset($car['car_color']) && $car['car_color'] !== null
                        ? trim($car['car_color'])
                        : null,
                    'expenses' => isset($car['expenses']) && $car['expenses'] !== ''
                        ? (float) $car['expenses']
                        : null,
                    'dinar' => isset($car['dinar']) && $car['dinar'] !== '' && $car['dinar'] !== null
                        ? (float) $car['dinar']
                        : null,
                    'hunter_price_p' => $car['hunter_price_p'] ?? null,
                    'hunter_price_s' => $car['hunter_price_s'] ?? null,
                ];
            })
            ->filter(function ($car) {
                return !empty($car['vin']);
            });

        if ($carsPayload->isEmpty() && $request->vin) {
            $carsPayload = collect([[
                'vin' => trim($request->vin),
                'car_number' => $request->car_number ? trim($request->car_number) : null,
                'year' => $request->year !== null ? (int) $request->year : null,
                'car_type' => $request->car_type ? trim($request->car_type) : null,
                'car_color' => $request->car_color ? trim($request->car_color) : null,
                'expenses' => $request->expenses !== null ? (float) $request->expenses : null,
            ]]);
        }

        if ($carsPayload->isEmpty()) {
            return Response::json(['message' => 'VIN is required'], 422);
        }

        if (empty($client_id) || $client_id == 0) {
            $client = new User;
            $client->name = $request->client_name;
            $client->phone = $request->client_phone;
            $client->created = Carbon::now()->format('Y-m-d');
            $client->type_id = $this->accounting->userClient();
            $client->owner_id = $owner_id;
            $client->year_date = $year_date;
            $client->save();
            Wallet::create(['user_id' => $client->id, 'balance' => 0]);
            $client_id = $client->id;
        }

        $createdCars = collect();
        $incomingTags = $request->get('tags', []);
        $directDiscountBase = SystemConfig::directDiscountBase();

        DB::transaction(function () use (
            $request,
            $carsPayload,
            $owner_id,
            $year_date,
            $client_id,
            $results,
            $checkout,
            $shipping_dolar,
            $coc_dolar,
            $container_open,
            $dinar,
            $dolar_price_input,
            $calc_rate,
            $expenses,
            $land_shipping,
            $land_shipping_dinar,
            $incomingTags,
            $directDiscountBase,
            &$maxNo,
            &$createdCars
        ) {
            foreach ($carsPayload as $carData) {
                $maxNo += 1;

                $carDinar = $carData['dinar'] ?? $dinar;

                $car = Car::create([
                    'note' => $request->note ?? '',
                    'no' => $maxNo,
                    'car_owner' => $request->car_owner,
                    'car_type' => $carData['car_type'] ?: $request->car_type,
                    'vin' => $carData['vin'],
                    'car_number' => $carData['car_number'],
                    'dinar' => $carDinar,
                    'dolar_price' => $dolar_price_input,
                    'shipping_dolar' => $shipping_dolar,
                    'coc_dolar' => $coc_dolar,
                    'container_open' => $container_open,
                    'checkout' => $checkout,
                    'total' => 0,
                    'paid' => 0,
                    'discount' => 0,
                    'year' => $carData['year'] ?? $request->year,
                    'year_date' => $year_date,
                    'car_color' => $carData['car_color'] ?: $request->car_color,
                    'date' => $request->date,
                    'expenses' => $carData['expenses'] ?? $expenses,
                    'client_id' => $client_id,
                    'results' => $results,
                    'owner_id' => $owner_id,
                    'land_shipping' => $land_shipping,
                    'land_shipping_dinar' => $land_shipping_dinar,
                    'profit' => 0,
                    'registration_sync_sales' => 0,
                    'car_price' => 0,
                    'direct_discount_base' => $directDiscountBase,
                ]);

                if (!empty($carData['hunter_price_p']) || !empty($carData['hunter_price_s'])) {
                    $hunter = \App\Models\Hunter::where('vin', $carData['vin'])->where('status', 2)->first();
                    if ($hunter) {
                        $hunter->update([
                            'price_p' => $carData['hunter_price_p'] ?? $hunter->price_p,
                            'price_s' => $carData['hunter_price_s'] ?? $hunter->price_s,
                        ]);
                    }
                }

                $carExpenses = $carData['expenses'] ?? $expenses;
                $effectiveRate = (float) $calc_rate;
                if ($effectiveRate <= 0) {
                    $effectiveRate = 1.0;
                }
                $dolar_custom = (int) ($carDinar / $effectiveRate);
                $land_shipping_dinar_custom = (int) ($land_shipping_dinar / $effectiveRate);
                $total_amount = $checkout + $shipping_dolar + $carExpenses + $coc_dolar + $container_open + $dolar_custom + $land_shipping + $land_shipping_dinar_custom;
                $car->update([
                    'total' => $total_amount,
                    'profit' => ($total_amount * -1),
                ]);

                $this->syncCarTags($car, $incomingTags, $owner_id);

                $createdCars->push($car);
            }
        });

        try {
            $client = User::find($client_id);
            if ($client && $createdCars->isNotEmpty()) {
                app(WhatsAppQueueService::class)->notifyCarAdded($client, $createdCars);
            }
        } catch (\Throwable $e) {
            \Log::warning('WhatsApp car-added notify failed', ['message' => $e->getMessage()]);
        }

        return Response::json('ok', 200);
    }
    public function updateCarsP(Request $request)
    {
        $owner_id=Auth::user()->owner_id;

        $car_id=$request->id??0;
        $maxNo = Car::max('no');

        if($car_id){
            $no = $request->no;
        }else{
            $no = $maxNo + 1;
        }
        $car=Car::with('client')->find($request->id);


        if(!isset($no)){
            $no=$car->no;
           
        }
        $images=[];
        $checkout=$request->checkout ;
        $shipping_dolar=$request->shipping_dolar ;
        $coc_dolar=$request->coc_dolar;
        $container_open=$request->container_open ?? 0;
        $land_shipping=$request->land_shipping;
        $land_shipping_dinar=$request->land_shipping_dinar;

        $dinar=$request->dinar;
        $expenses=($request->expenses??0);
        $expensesBreakdownItems = null;

        if ($request->has('expenses_breakdown')) {
            $expensesBreakdownItems = CarExpenseBreakdownService::normalizeItems($request->input('expenses_breakdown', []));
            if (count($expensesBreakdownItems) > 0) {
                $expenses = CarExpenseBreakdownService::sumPurchase($expensesBreakdownItems);
            }
        }

        // keep original exchange rate as entered
        $dolar_price_input = $request->dolar_price;
        // calculate effective rate for math
        $calc_rate = $dolar_price_input;
        if($calc_rate==0){
            $calc_rate=1;
        }elseif($calc_rate > 9999){
            $calc_rate=$calc_rate/100;
        }else{
            $calc_rate=$calc_rate;
        }

        $total = (int)(($checkout+$shipping_dolar+ $coc_dolar + $container_open +(int)($dinar / ($calc_rate))+(int)($land_shipping_dinar / ($calc_rate))+$expenses+$land_shipping) ??0);
        $profit=$car->total_s-$total;

        if($car->client_id == $request->client_id)
        {

        }else{
            $desc="نقل السيارة";
            if($car->results==0){
                if($car->total_s){
                    $this->accountingController->decreaseWallet($car->total_s, $desc,$car->client_id,$car->id,'App\Models\User');
                    $this->accountingController->increaseWallet($car->total_s, $desc,$request->client_id,$car->id,'App\Models\User');
                }
            }
            if($car->results==1){
                if($car->total_s){
                    $this->accountingController->decreaseWallet($car->total_s-$car->paid, $desc,$car->client_id,$car->id,'App\Models\User');
                    $this->accountingController->increaseWallet($car->total_s-$car->paid, $desc,$request->client_id,$car->id,'App\Models\User');

                
                }
            }
        }
            $dataToUpdate = $request->all();
            
            // Ensure car_number is preserved as string (don't convert to integer)
            if ($request->has('car_number')) {
                $dataToUpdate['car_number'] = (string) $request->car_number;
            }

            // If 'purchase_price' and 'paid_amount' are calculated separately, add them to $dataToUpdate
            $dataToUpdate['total']=$total;
            $dataToUpdate['profit']=$profit;

            if ($request->has('expenses_breakdown')) {
                $dataToUpdate['expenses'] = $expenses;
                $dataToUpdate['expenses_breakdown'] = ($expensesBreakdownItems && count($expensesBreakdownItems) > 0)
                    ? $expensesBreakdownItems
                    : null;
            }
            
            if($car->paid || $newDiscount !== (int) ($car->discount ?? 0)){
                if($total > $car->paid +$car->discount){
                    $dataToUpdate['results'] = 1  ;
                }elseif($total == $car->paid+$car->discount){
                    $dataToUpdate['results'] = 2  ;
                }else{
                    $dataToUpdate['results'] = 0  ;
                }
            }

            //$this->accountingController->increaseWallet(($total-$car->total), $descClient,$car->client_id,$car->id,'App\Models\User');
            $car->update($dataToUpdate);
            $this->syncCarTags($car, $request->get('tags', []), $owner_id);


        return Response::json('ok', 200);    
    }
    public function updateCarsS(Request $request)
    {
        $request->validate(['discount' => ['nullable', 'numeric', 'min:0']]);

        $owner_id=Auth::user()->owner_id;

        $car_id=$request->id??0;

        $maxNo = Car::max('no');

        if($car_id){
            $no = $request->no;
        }else{
            $no = $maxNo + 1;
        }
        $car=Car::find($car_id);
        if(!isset($no)){
            $no=$car->no;
           
        }
        $images=[];
        
        // حساب المبيعات (Sales)
        $checkout_s=$request->checkout_s ;
        $shipping_dolar_s=$request->shipping_dolar_s ;
        $coc_dolar_s=$request->coc_dolar_s ;
        $container_open_s=$request->container_open_s ?? 0;
        $dinar_s=$request->dinar_s ;
        $land_shipping_s=$request->land_shipping_s;
        $land_shipping_dinar_s=$request->land_shipping_dinar_s;
        $expenses_s=($request->expenses_s??0);
        $expensesBreakdownItems = null;

        if ($request->has('expenses_breakdown')) {
            $expensesBreakdownItems = CarExpenseBreakdownService::normalizeItems($request->input('expenses_breakdown', []));
            if (count($expensesBreakdownItems) > 0) {
                $expensesBreakdownItems = CarExpenseBreakdownService::initSalesFromPurchase($expensesBreakdownItems);
                $expenses_s = CarExpenseBreakdownService::sumSales($expensesBreakdownItems);
            }
        }

        $dolar_price_s=$request->dolar_price_s ;
        if($dolar_price_s==0){
            $dolar_price_s=1;
        }elseif($dolar_price_s > 9999){
            $dolar_price_s=$dolar_price_s/100;
        }else{
            $dolar_price_s=$dolar_price_s;
        }
        $total_s = (($checkout_s+$shipping_dolar_s+ $coc_dolar_s + $container_open_s +(int)($dinar_s / ($dolar_price_s))+(int)($land_shipping_dinar_s / ($dolar_price_s))+$expenses_s+$land_shipping_s) ??0);
        $newDiscount = $request->has('discount') ? (int) $request->input('discount') : (int) ($car->discount ?? 0);
        if ($newDiscount > $total_s) {
            return Response::json(['message' => 'الخصم لا يمكن أن يتجاوز مجموع السيارة'], 422);
        }
        
        // حساب المشتريات (Purchases) - إذا تم تعديل expenses
        if($request->has('expenses')) {
            $checkout=$request->checkout ?? $car->checkout;
            $shipping_dolar=$request->shipping_dolar ?? $car->shipping_dolar;
            $coc_dolar=$request->coc_dolar ?? $car->coc_dolar;
            $container_open=$request->container_open ?? $car->container_open ?? 0;
            $dinar=$request->dinar ?? $car->dinar;
            $land_shipping=$request->land_shipping ?? $car->land_shipping;
            $land_shipping_dinar=$request->land_shipping_dinar ?? $car->land_shipping_dinar;
            $expenses=($request->expenses??0);
            $dolar_price=$request->dolar_price ?? $car->dolar_price;
            
            if($dolar_price==0){
                $dolar_price=1;
            }elseif($dolar_price > 9999){
                $dolar_price=$dolar_price/100;
            }
            
            $total = (($checkout+$shipping_dolar+$coc_dolar+$container_open+(int)($dinar/($dolar_price))+(int)($land_shipping_dinar/($dolar_price))+$expenses+$land_shipping) ??0);
        } else {
            $total = $car->total;
        }
        
        $profit=$total_s-$total;
        $descClient = trans('text.editExpenses').' '.$total_s-$car->total_s.' '.trans('text.for_car').$car->car_type.' '.$car->vin;
        $walletChange = ($total_s - $car->total_s) - ($newDiscount - (int) ($car->discount ?? 0));
        if ($walletChange !== 0) {
            $this->accountingController->increaseWallet($walletChange, $descClient, $car->client_id, $car->id, 'App\Models\User');
        }
            // Extract the relevant fields from the $request object
            $dataToUpdate = $request->all();
            // Ensure car_number is preserved as string (don't convert to integer)
            if ($request->has('car_number')) {
                $dataToUpdate['car_number'] = (string) $request->car_number;
            }
            // If 'purchase_price' and 'paid_amount' are calculated separately, add them to $dataToUpdate
            $dataToUpdate['total']=$total;
            $dataToUpdate['total_s']=$total_s;
            $dataToUpdate['profit']=$profit;
            $dataToUpdate['discount'] = $newDiscount;

            if ($request->has('expenses_breakdown')) {
                $dataToUpdate['expenses_s'] = $expenses_s;
                if ($expensesBreakdownItems && count($expensesBreakdownItems) > 0) {
                    $dataToUpdate['expenses_breakdown'] = $expensesBreakdownItems;

                    // مزامنة مصاريف المشتريات من البنود (مثلاً بند أُضيف من المبيعات)
                    $expenses = CarExpenseBreakdownService::sumPurchase($expensesBreakdownItems);
                    $dataToUpdate['expenses'] = $expenses;

                    $checkout = $request->checkout ?? $car->checkout;
                    $shipping_dolar = $request->shipping_dolar ?? $car->shipping_dolar;
                    $coc_dolar = $request->coc_dolar ?? $car->coc_dolar;
                    $container_open = $request->container_open ?? $car->container_open ?? 0;
                    $dinar = $request->dinar ?? $car->dinar;
                    $land_shipping = $request->land_shipping ?? $car->land_shipping;
                    $land_shipping_dinar = $request->land_shipping_dinar ?? $car->land_shipping_dinar;
                    $dolar_price = $request->dolar_price ?? $car->dolar_price;
                    if ($dolar_price == 0) {
                        $dolar_price = 1;
                    } elseif ($dolar_price > 9999) {
                        $dolar_price = $dolar_price / 100;
                    }
                    $total = (($checkout+$shipping_dolar+$coc_dolar+$container_open+(int)($dinar/($dolar_price))+(int)($land_shipping_dinar/($dolar_price))+$expenses+$land_shipping) ??0);
                    $dataToUpdate['total'] = $total;
                    $dataToUpdate['profit'] = $total_s - $total;
                } else {
                    // حذف كل البنود من المبيعات → امسح التفصيل وزامِن المجاميع
                    $dataToUpdate['expenses_breakdown'] = null;
                    $expenses = (int) ($request->expenses ?? 0);
                    $dataToUpdate['expenses'] = $expenses;
                    $dataToUpdate['expenses_s'] = (int) $expenses_s;

                    $checkout = $request->checkout ?? $car->checkout;
                    $shipping_dolar = $request->shipping_dolar ?? $car->shipping_dolar;
                    $coc_dolar = $request->coc_dolar ?? $car->coc_dolar;
                    $container_open = $request->container_open ?? $car->container_open ?? 0;
                    $dinar = $request->dinar ?? $car->dinar;
                    $land_shipping = $request->land_shipping ?? $car->land_shipping;
                    $land_shipping_dinar = $request->land_shipping_dinar ?? $car->land_shipping_dinar;
                    $dolar_price = $request->dolar_price ?? $car->dolar_price;
                    if ($dolar_price == 0) {
                        $dolar_price = 1;
                    } elseif ($dolar_price > 9999) {
                        $dolar_price = $dolar_price / 100;
                    }
                    $total = (($checkout+$shipping_dolar+$coc_dolar+$container_open+(int)($dinar/($dolar_price))+(int)($land_shipping_dinar/($dolar_price))+$expenses+$land_shipping) ??0);
                    $dataToUpdate['total'] = $total;
                    $dataToUpdate['profit'] = $total_s - $total;
                }
            }

            if($car->paid){
                if($total_s >($car->paid+$newDiscount)){
                    $dataToUpdate['results'] = 1  ;
                }elseif($total_s==$car->paid+$newDiscount){
                    $dataToUpdate['results'] = 2  ;
                }else{
                    $dataToUpdate['results'] = 0  ;
                }
            }


            // Update the car model
            $car->update($dataToUpdate);
            $this->syncCarTags($car, $request->get('tags', []), $owner_id);
            

        return Response::json('ok', 200);    
    }
    public function getIndexExpenses () {

        $expenses = Expenses::with('user')->paginate(10);
        return Response::json($expenses, 200);    

    }
    public function bulkUpdateCarsP(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $carIds = $request->get('car_ids', []);
        if (!is_array($carIds) || empty($carIds)) {
            return Response::json(['message' => 'car_ids is required'], 422);
        }

        $cars = Car::whereIn('id', $carIds)->where('owner_id', $owner_id)->get();
        if ($cars->isEmpty()) {
            return Response::json('ok', 200);
        }

        $requestData = $request->all();
        $allowedFields = [
            'dolar_price',
            'shipping_dolar',
            'coc_dolar',
            'container_open',
            'checkout',
            'expenses',
            'land_shipping',
            'land_shipping_dinar',
            'note',
            'date',
        ];

        foreach ($cars as $car) {
            $checkout = array_key_exists('checkout', $requestData) ? (float)$requestData['checkout'] : ($car->checkout ?? 0);
            $shipping_dolar = array_key_exists('shipping_dolar', $requestData) ? (float)$requestData['shipping_dolar'] : ($car->shipping_dolar ?? 0);
            $coc_dolar = array_key_exists('coc_dolar', $requestData) ? (float)$requestData['coc_dolar'] : ($car->coc_dolar ?? 0);
            $container_open = array_key_exists('container_open', $requestData) ? (float)$requestData['container_open'] : ($car->container_open ?? 0);
            $expenses = array_key_exists('expenses', $requestData) ? (float)$requestData['expenses'] : ($car->expenses ?? 0);
            $land_shipping = array_key_exists('land_shipping', $requestData) ? (float)$requestData['land_shipping'] : ($car->land_shipping ?? 0);
            $land_shipping_dinar = array_key_exists('land_shipping_dinar', $requestData) ? (float)$requestData['land_shipping_dinar'] : ($car->land_shipping_dinar ?? 0);
            $dolar_price_input = array_key_exists('dolar_price', $requestData)
                ? (float)$requestData['dolar_price']
                : ($car->dolar_price ?? 1);

            $calc_rate = $dolar_price_input;
            if ($calc_rate == 0) {
                $calc_rate = 1;
            } elseif ($calc_rate > 9999) {
                $calc_rate = $calc_rate / 100;
            }

            $dinar = $car->dinar ?? 0;
            $dolar_custom = (int)($dinar / $calc_rate);
            $land_shipping_dinar_custom = (int)($land_shipping_dinar / $calc_rate);
            $total = (int)(
                ($checkout + $shipping_dolar + $coc_dolar + $container_open
                + $dolar_custom
                + $land_shipping_dinar_custom
                + $expenses + $land_shipping) ?? 0
            );
            $profit = $car->total_s - $total;

            $dataToUpdate = [];
            foreach ($allowedFields as $field) {
                if (array_key_exists($field, $requestData)) {
                    $dataToUpdate[$field] = $requestData[$field];
                }
            }

            $dataToUpdate['total'] = $total;
            $dataToUpdate['profit'] = $profit;
            $dataToUpdate['dolar_price'] = $dolar_price_input;

            if ($car->paid) {
                if ($total > $car->paid + $car->discount) {
                    $dataToUpdate['results'] = 1;
                } elseif ($total == $car->paid + $car->discount) {
                    $dataToUpdate['results'] = 2;
                } else {
                    $dataToUpdate['results'] = 0;
                }
            }

            $car->update($dataToUpdate);
            if ($request->has('tags')) {
                $this->syncCarTags($car, $request->get('tags', []), $owner_id);
            }
        }

        return Response::json('ok', 200);
    }
    public function bulkUpdateCarsS(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $carIds = $request->get('car_ids', []);
        if (!is_array($carIds) || empty($carIds)) {
            return Response::json(['message' => 'car_ids is required'], 422);
        }

        $cars = Car::whereIn('id', $carIds)->where('owner_id', $owner_id)->get();
        if ($cars->isEmpty()) {
            return Response::json('ok', 200);
        }

        $requestData = $request->all();
        $allowedFields = [
            'dolar_price_s',
            'shipping_dolar_s',
            'coc_dolar_s',
            'container_open_s',
            'checkout_s',
            'expenses_s',
            'land_shipping_s',
            'land_shipping_dinar_s',
            'note',
            'date',
        ];

        foreach ($cars as $car) {
            $checkout_s = array_key_exists('checkout_s', $requestData) ? (float)$requestData['checkout_s'] : ($car->checkout_s ?? 0);
            $shipping_dolar_s = array_key_exists('shipping_dolar_s', $requestData) ? (float)$requestData['shipping_dolar_s'] : ($car->shipping_dolar_s ?? 0);
            $coc_dolar_s = array_key_exists('coc_dolar_s', $requestData) ? (float)$requestData['coc_dolar_s'] : ($car->coc_dolar_s ?? 0);
            $container_open_s = array_key_exists('container_open_s', $requestData) ? (float)$requestData['container_open_s'] : ($car->container_open_s ?? 0);
            $expenses_s = array_key_exists('expenses_s', $requestData) ? (float)$requestData['expenses_s'] : ($car->expenses_s ?? 0);
            $land_shipping_s = array_key_exists('land_shipping_s', $requestData) ? (float)$requestData['land_shipping_s'] : ($car->land_shipping_s ?? 0);
            $land_shipping_dinar_s = array_key_exists('land_shipping_dinar_s', $requestData) ? (float)$requestData['land_shipping_dinar_s'] : ($car->land_shipping_dinar_s ?? 0);
            $dolar_price_s_input = array_key_exists('dolar_price_s', $requestData)
                ? (float)$requestData['dolar_price_s']
                : ($car->dolar_price_s ?? 1);

            $calc_rate_s = $dolar_price_s_input;
            if ($calc_rate_s == 0) {
                $calc_rate_s = 1;
            } elseif ($calc_rate_s > 9999) {
                $calc_rate_s = $calc_rate_s / 100;
            }

            $dinar_s = $car->dinar_s ?? 0;
            $dolar_custom_s = (int)($dinar_s / $calc_rate_s);
            $land_shipping_dinar_custom_s = (int)($land_shipping_dinar_s / $calc_rate_s);
            $total_s = (($checkout_s + $shipping_dolar_s + $coc_dolar_s + $container_open_s
                + $dolar_custom_s
                + $land_shipping_dinar_custom_s
                + $expenses_s + $land_shipping_s) ?? 0);
            $profit = $total_s - $car->total;
            $descClient = trans('text.editExpenses') . ' ' . ($total_s - $car->total_s) . ' ' . trans('text.for_car') . $car->car_type . ' ' . $car->vin;
            $this->accountingController->increaseWallet($total_s - $car->total_s, $descClient, $car->client_id, $car->id, 'App\Models\User');

            $dataToUpdate = [];
            foreach ($allowedFields as $field) {
                if (array_key_exists($field, $requestData)) {
                    $dataToUpdate[$field] = $requestData[$field];
                }
            }
            $dataToUpdate['total_s'] = $total_s;
            $dataToUpdate['profit'] = $profit;
            $dataToUpdate['dolar_price_s'] = $dolar_price_s_input;

            if ($car->paid) {
                if ($total_s > ($car->paid + $car->discount)) {
                    $dataToUpdate['results'] = 1;
                } elseif ($total_s == $car->paid + $car->discount) {
                    $dataToUpdate['results'] = 2;
                } else {
                    $dataToUpdate['results'] = 0;
                }
            }

            $car->update($dataToUpdate);
            if ($request->has('tags')) {
                $this->syncCarTags($car, $request->get('tags', []), $owner_id);
            }
        }

        return Response::json('ok', 200);
    }

    public function payCar(Request $request)
    {
        $authUser = auth()->user();   
        $client_id =$request->client_id;
        $pay_price =(int)$request->pay_price??0;
        $paid_amount_pay =(int)$request->paid_amount_pay??0;

        if( $client_id==0){
            $client = new User;
            $client->name = $request->client_name;
            $client->phone = $request->client_phone;
            $client->type_id = $this->accounting->userClient();
            $client->created =Carbon::now()->format('Y-m-d');
            $client->save();
            Wallet::create(['user_id' => $client->id,'balance'=>$pay_price-$paid_amount_pay]);
            $client_id=$client->id;
        }else{
            $wallet = Wallet::where('user_id',$client_id)->first();
            $wallet->increment('balance',$pay_price-$paid_amount_pay); 
        }

        $car=Car::find($request->id);
        if($car->id){
                $car->update([
                'note_pay' =>$request->note_pay,
                'client_id'=> $client_id ,
                'pay_data'=> Carbon::now()->format('Y-m-d'),
                'pay_price'=>$pay_price,
                'paid_amount_pay' =>  $paid_amount_pay,
                'results'=>1
                 ]);
                $desc=trans('text.buyCar').' '.$car->pay_price.trans('text.payDone').$car->paid_amount_pay;
                $this->accountingController->increaseWallet($car->paid_amount_pay, $desc,$this->accounting->inAccount()->id,$car->id,'App\Models\Car');
                if($pay_price-$paid_amount_pay >= 0){
                    $this->accountingController->increaseWallet($pay_price-$paid_amount_pay, $desc,$this->accounting->debtAccount()->id,$car->id,'App\Models\Car');
                }
                if($pay_price==$paid_amount_pay){
                    $car->increment('results'); 
                }
            }
            return Response::json('ok', 200);    
    }
    public function getIndexCar(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $car_have_expenses = $request->car_have_expenses ?? '';
        $user_id = $request->get('user_id') ?? '';
        $q = $request->get('q') ?? '';
        $from = $request->get('from') ?? 0;
        $to = $request->get('to') ?? 0;
        $get_image = $request->get('get_image') ?? 0;
        $limit = $request->get('limit') ?? 15;
        $printExcel = $request->get('printExcel') ?? 0;
        $online_contract = $request->get('online_contract') ?? 0;
        $tag = $request->get('tag') ?? '';
        // بناء الاستعلام الأساسي مع تحسين الأداء
        $baseQuery = Car::query()->where('owner_id', $owner_id);
        
        // إضافة فلاتر إضافية
        if ($car_have_expenses !== '' && $car_have_expenses !== null) {
            if ((string) $car_have_expenses === (string) CarExpensesController::CAR_HAVE_EXPENSES_LINKED) {
                CarExpensesController::applyLinkedCarsFilter($baseQuery);
            } else {
                $baseQuery->where('car_have_expenses', $car_have_expenses);
            }
        }
        
        if ($from && $to) {
            $baseQuery->whereBetween('date', [$from, $to]);
        }
        
        if ($user_id) {
            $baseQuery->where('client_id', $user_id);
        }
        if ($tag !== null && $tag !== '') {
            $baseQuery->whereHas('tags', function ($query) use ($tag) {
                if (is_numeric($tag)) {
                    $query->where('car_tags.id', (int) $tag);
                } else {
                    $query->where('car_tags.name', trim((string) $tag));
                }
            });
        }
        
        // تطبيق البحث النصي المحسن
        if ($q) {
            $baseQuery->where(function ($query) use ($q) {
                $query->where('car_number', 'LIKE', '%' . $q . '%')
                      ->orWhere('vin', 'LIKE', '%' . $q . '%')
                      ->orWhere('car_type', 'LIKE', '%' . $q . '%')
                      ->orWhereHas('client', function ($subquery) use ($q) {
                          $subquery->where('name', 'LIKE', '%' . $q . '%');
                      });
            });
        }

        if ($printExcel) {
            $filename = trim(($from ?: 'all') . '_' . ($to ?: 'all')) . '_cars.xlsx';

            return Excel::download(new Exportcar($from, $to, $user_id, $owner_id, $tag, $q), $filename);
        }

        // حساب الإحصائيات بعد تطبيق الفلاتر (تحسين مهم)
        $resultsDinar = $baseQuery->sum('dinar');
        $resultsDollar = $baseQuery->sum('total');
        $resultsTotalS = $baseQuery->sum('total_s');
        $resultsProfit = $baseQuery->sum('profit');
        $resultsPaid = $baseQuery->sum('paid');
        $totalCars = $baseQuery->count();

        $relations = ['client:id,name', 'tags:id,name'];
        if ($car_have_expenses !== '' && $car_have_expenses !== null) {
            $relations[] = 'carexpenses';
        }

        // جلب البيانات مع العلاقات المطلوبة فقط
        if($get_image){
            // جلب البيانات مع الصور (أبطأ لكن يحتوي على الصور)
            $data = $baseQuery->with(array_merge($relations, ['CarImages']))
                             ->orderBy('no', 'DESC')
                             ->paginate($limit)
                             ->toArray();
        } else if($online_contract){
            $data = $baseQuery->with(array_merge($relations, ['contract', 'exitcar']))
                             ->orderBy('no', 'DESC')
                             ->paginate($limit)
                             ->toArray();
        }
        else {
            // جلب البيانات بدون الصور (أسرع للأداء)
            $data = $baseQuery->with($relations)
                             ->orderBy('no', 'DESC')
                             ->paginate($limit)
                             ->toArray();
        }
     
        
        // إضافة الإحصائيات
        $data['resultsDinar'] = $resultsDinar;
        $data['resultsDollar'] = $resultsDollar;
        $data['totalCars'] = $totalCars;
        $data['resultsProfit'] = $resultsProfit;
        $data['resultsPaid'] = $resultsPaid;
        $data['resultsTotalS'] = $resultsTotalS;

        if ((string) $car_have_expenses === '1') {
            $expenseCarIds = (clone $baseQuery)->pluck('id');
            if ($expenseCarIds->isNotEmpty()) {
                $expenseTotals = CarExpenses::whereIn('car_id', $expenseCarIds)
                    ->selectRaw('COALESCE(SUM(amount_dollar), 0) as total_dollar, COALESCE(SUM(amount_dinar), 0) as total_dinar')
                    ->first();
                $data['expensesTotalDollar'] = (float) ($expenseTotals->total_dollar ?? 0);
                $data['expensesTotalDinar'] = (float) ($expenseTotals->total_dinar ?? 0);
            } else {
                $data['expensesTotalDollar'] = 0;
                $data['expensesTotalDinar'] = 0;
            }
        }

        if (!empty($data['data']) && (string) $car_have_expenses === (string) CarExpensesController::CAR_HAVE_EXPENSES_LINKED) {
            $data['data'] = CarExpensesController::enrichCarsWithLinkRates($data['data'])->values()->all();
        }

        $config = SystemConfig::first();

        return Response::json($data, 200);
    }
    public function getIndexCarSearch(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $term = trim((string) ($request->get('q') ?? ''));
        
        // إذا كان البحث فارغ، إرجاع مصفوفة فارغة
        if (empty($term)) {
            return Response::json(['data' => [], 'total' => 0], 200);
        }
        
        // بناء الاستعلام المحسن
        $query = Car::query()
            ->select(['id', 'vin', 'car_number', 'car_type', 'car_color', 'year', 'client_id', 'car_have_expenses', 'no', 'created_at', 'total', 'total_s', 'results'])
            ->where('owner_id', $owner_id);

        if ($request->boolean('for_registration')) {
            $query->where('car_have_expenses', 0);
        }
        
        // مطابقة جزئية: يكفي جزء من الشانصي (مثل آخر 6 أرقام) وليس شرط كتابته كاملاً
        $query->where(function ($q) use ($term) {
            $q->where('vin', 'LIKE', '%' . $term . '%')
              ->orWhere('car_number', 'LIKE', '%' . $term . '%')
              ->orWhere('car_type', 'LIKE', '%' . $term . '%')
              ->orWhereHas('client', function ($subquery) use ($term) {
                  $subquery->where('name', 'LIKE', '%' . $term . '%');
              });
        });
        
        // تحميل العلاقة المطلوبة فقط وتحسين الأداء
        $data = $query->with(['client:id,name'])
                     ->orderBy('no', 'DESC')
                     ->limit(50) // تحديد حد أقصى للنتائج لتحسين الأداء
                     ->get();
        
        return Response::json($data, 200);
    }
    public function addToBox()
    {
        // Capital account (main@account.com) retired — no journal entry.
        return Response::json('ok', 200);    
    }
    public function withDrawFromBox()
    {
        // Capital account (main@account.com) retired — no journal entry.
        return Response::json('ok', 200);    
    }

    public function DelCar(Request $request){
        $owner_id=Auth::user()->owner_id;

        $car=Car::with('client')->find($request->id);
        
        if (!$car) {
            return Response::json(['error' => 'السيارة غير موجودة'], 404);
        }
        
        if (!$car->client) {
            return Response::json(['error' => 'بيانات التاجر غير موجودة'], 404);
        }
        
        $desc=' مرتج حذف سيارة'.($car->total ?? 0);
        $wallet = Wallet::where('user_id',$car->client_id)->first();
        
        if($car->results == 0 && ($car->total_s ?? 0) !=0){
            $trans = $this->accountingController->decreaseWallet($car->total_s ?? 0 , $desc,$car->client->id,$car->id,'App\Models\Car');
        }
        if($car->results == 1){
            $trans = $this->accountingController->decreaseWallet(($car->total_s ?? 0)-($car->paid ?? 0) , $desc,$car->client->id,$car->id,'App\Models\Car');
        }
        $car->delete();
        $this->renumberCarNos();
        return Response::json('delete is done', 200);
    }

    /**
     * Portable car.no resequence (MySQL user variables are not available on SQLite).
     */
    protected function renumberCarNos(): void
    {
        $ids = DB::table('car')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('id');

        $n = 1;
        foreach ($ids as $id) {
            DB::table('car')->where('id', $id)->update(['no' => $n]);
            $n++;
        }
    }

    public function getCarTags(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $tags = CarTag::where('owner_id', $owner_id)
            ->withCount('cars as cars_count')
            ->orderBy('name')
            ->get(['id', 'name']);
        return Response::json($tags, 200);
    }

    public function printCarTagDetails(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $tag_id = (int) $request->get('tag_id', 0);
        $from = $request->get('from');
        $to = $request->get('to');
        if ($tag_id <= 0) {
            abort(404);
        }

        $tag = CarTag::where('owner_id', $owner_id)->findOrFail($tag_id);
        $tag->loadCount('cars');

        $carsQuery = $tag->cars()
            ->with(['client:id,name'])
            ->orderBy('id', 'desc');

        if (!empty($from) && !empty($to)) {
            $carsQuery->whereBetween('date', [$from, $to]);
        }

        $cars = $carsQuery->get(['id', 'car_type', 'vin', 'car_number', 'client_id', 'date', 'year', 'total_s', 'paid', 'discount']);

        $config = SystemConfig::first();

        return view('carTagDetails', compact('config', 'tag', 'cars', 'from', 'to'));
    }

    public function storeCarTag(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);
        $name = trim($validated['name']);
        $tag = CarTag::firstOrCreate(
            ['owner_id' => $owner_id, 'name' => $name],
            ['owner_id' => $owner_id, 'name' => $name]
        );
        return Response::json($tag, 201);
    }

    public function deleteCarTag(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $id = (int) $request->input('id');
        $tag = CarTag::where('id', $id)->where('owner_id', $owner_id)->first();
        if (!$tag) {
            return Response::json(['message' => 'غير مصرح'], 403);
        }
        $tag->delete();
        return Response::json(['message' => 'تم حذف التاغ'], 200);
    }

    public function getCarsForTagManagement(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $q = trim((string) $request->get('q', ''));
        $limit = (int) $request->get('limit', 100);
        if ($limit < 1 || $limit > 500) {
            $limit = 100;
        }

        $query = Car::with(['client:id,name', 'tags:id,name'])
            ->where('owner_id', $owner_id)
            ->orderBy('id', 'desc');

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('vin', 'LIKE', '%' . $q . '%')
                    ->orWhere('car_number', 'LIKE', '%' . $q . '%')
                    ->orWhere('car_type', 'LIKE', '%' . $q . '%')
                    ->orWhereHas('client', function ($c) use ($q) {
                        $c->where('name', 'LIKE', '%' . $q . '%');
                    });
            });
        }

        $cars = $query->limit($limit)->get([
            'id', 'car_type', 'vin', 'car_number', 'client_id', 'date', 'year'
        ]);

        return Response::json($cars, 200);
    }

    public function addTagToCar(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $validated = $request->validate([
            'car_id' => ['required', 'integer', 'exists:car,id'],
            'tag_id' => ['nullable', 'integer'],
            'tag_name' => ['nullable', 'string', 'max:255'],
        ]);

        $car = Car::where('id', (int) $validated['car_id'])->where('owner_id', $owner_id)->firstOrFail();

        $tagId = isset($validated['tag_id']) ? (int) $validated['tag_id'] : 0;
        $tagName = isset($validated['tag_name']) ? trim((string) $validated['tag_name']) : '';

        if (!$tagId && $tagName === '') {
            return Response::json(['message' => 'يرجى اختيار أو كتابة التاغ'], 422);
        }

        if ($tagId) {
            $tag = CarTag::where('id', $tagId)->where('owner_id', $owner_id)->firstOrFail();
        } else {
            $tag = CarTag::firstOrCreate(
                ['owner_id' => $owner_id, 'name' => $tagName],
                ['owner_id' => $owner_id, 'name' => $tagName]
            );
        }

        $car->tags()->syncWithoutDetaching([$tag->id]);

        return Response::json([
            'message' => 'تمت إضافة التاغ للسيارة',
            'car' => $car->fresh()->load(['tags:id,name', 'client:id,name']),
        ], 200);
    }

    public function removeTagFromCar(Request $request)
    {
        $owner_id = Auth::user()->owner_id;
        $validated = $request->validate([
            'car_id' => ['required', 'integer', 'exists:car,id'],
            'tag_id' => ['required', 'integer', 'exists:car_tags,id'],
        ]);

        $car = Car::where('id', (int) $validated['car_id'])->where('owner_id', $owner_id)->firstOrFail();
        $tag = CarTag::where('id', (int) $validated['tag_id'])->where('owner_id', $owner_id)->firstOrFail();

        $car->tags()->detach($tag->id);

        return Response::json([
            'message' => 'تمت إزالة التاغ من السيارة',
            'car' => $car->fresh()->load(['tags:id,name', 'client:id,name']),
        ], 200);
    }
    
}
