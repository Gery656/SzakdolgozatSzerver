<?php

namespace App\Http\Controllers;

use App\Models\BluetoothDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BluetoothDeviceController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return response()->json($request->user()->bluetoothDevices, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        // $validated = $request->validate([
        //     'deviceName' => 'required|string|max:20',
        //     'uuid' => 'required|uuid',
        //     'code' => 'required|string|max:20|unique:bluetooth_devices,code',
        // ]);

        $validator = Validator::make($request->all(), [
            'deviceName' => 'required|string|max:20',
            'uuid' => 'required|uuid',
            'code' => 'required|string|max:20|unique:bluetooth_devices,code',
        ], [
            'required' => ":attribute mező kitöltése kötelező!",
            'string' => ":attribute mezőnek szövegnek kell lennie!",
            'max' => ":attribute mező maximum :max karakter lehet!",
            'uuid' => ":attribute mezőnek valós uuid formátumnak kell lennie!",
            'unique' => ":attribute mezőnek egyedinek kell lennie!",
        ], [
            'deviceName' => 'Eszköz neve',
            'uuid' => 'UUID',
            'code' => 'Jelige',
        ]);

        $validated = $validator->validated();

        $newDevice = $request->user()->bluetoothDevices()->create($validated);

        return response()->json($newDevice, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        Validator::make(["id" => $id], ["id" => "integer"])->validate();

        $device = $request->user()->bluetoothDevices()->find($id);

        if (!$device) {
            return response()->json(["error" => "Bluetooth device not found"], 404);
        }

        return response()->json($device, 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        Validator::make(["id" => $id], ["id" => "integer"])->validate();

        $device = $request->user()->bluetoothDevices()->find($id);
        if (!$device) {
            return response()->json(["error" => "Bluetooth device not found"], 404);
        }

        // $validated = $request->validate([
        //     'deviceName' => 'string|max:20|required_without_all:uuid,code',
        //     'uuid' => 'uuid|required_without_all:deviceName,code',
        //     'code' => ['string', 'max:20', Rule::unique('bluetooth_devices')->ignore($device), 'required_without_all:deviceName,uuid'],
        // ]);

        $validator = Validator::make($request->all(), [
            'deviceName' => 'string|max:20|required_without_all:uuid,code',
            'uuid' => 'uuid|required_without_all:deviceName,code',
            'code' => ['string', 'max:20', Rule::unique('bluetooth_devices')->ignore($device), 'required_without_all:deviceName,uuid'],
        ], [
            'string' => ":attribute mezőnek szövegnek kell lennie!",
            'max' => ":attribute mező maximum :max karakterből állhat!",
            'required_without_all' => "Legalább egy mezőt módosítani kell!",
            'uuid' => ":attribute mezőnek valódi uuid formátumnak kell lennie!",
            'unique' => ":input már foglalt!",
        ], [
            'deviceName' => "Eszköz neve",
            'uuid' => "UUID",
            'code' => "Jelige",
        ]);

        $validated = $validator->validated();

        $device->deviceName = $validated['deviceName'] ?? $device->deviceName;
        $device->uuid = $validated["uuid"] ?? $device->uuid;
        $device->code = $validated["code"] ?? $device->code;
        $device->save();

        return response()->json($device, 201);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        Validator::make(["id" => $id], ["id" => "integer"])->validate();

        $device = $request->user()->bluetoothDevices()->find($id);

        if (!$device) {
            return response()->json(["error" => "Bluetooth device not found"], 404);
        }

        $device->delete();

        return response(status: 200);
    }
}
