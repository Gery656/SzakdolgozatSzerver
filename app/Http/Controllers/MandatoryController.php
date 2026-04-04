<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MandatoryController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request,$event_id)
    {
        Validator::make(["id"=>$event_id],["id"=>"integer"])->validate();

        $event = $request->user()->events()->find($event_id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        return response()->json($event->mandatoryToUsers()->select("name","email")->get(),200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, $event_id)
    {
        Validator::make(["id"=>$event_id],["id"=>"integer"])->validate();

        $event = $request->user()->events()->find($event_id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        $validator = Validator::make($request->all(),[
            'emails' => "required|array",
            "emails.*" => "required|email"
        ],[
            'required' =>":attribute mező kitöltése közelező!",
            'emails.*.required' =>"üres (:position. sor) mező kitöltése közelező!",
            'array' => ":attribute mezőnek egy listának kell lennie!",
            'email' => ":attribute egy email címnek kell lennie!",
        ],[
            'emails' => "Email címek",
            'emails.*' => ":input (:position. sor)",
        ]);
        $validated = $validator->validated();

        $emails = [...$validated["emails"]];
        $successfullyAdded = 0;
        $failedToAdd = [];
        $alreadyAssigned = [];

        foreach ($emails as $email) {

            $user = User::where('email',Str::lower($email))->first();

            if (!$user) {
                $failedToAdd[] = $email;
                continue;
            }

            if ($event->mandatoryToUsers()->where('email',Str::lower($email))->exists()) {
                $successfullyAdded += 1;
                $alreadyAssigned[]=$email;
                continue;
            }

            $event->mandatoryToUsers()->attach($user->id);
            $successfullyAdded +=1 ;
        }

        return response()->json(
        [
            "tried" => count($emails),
            "success" => $successfullyAdded,
            "failed" => count($emails)-$successfullyAdded,
            "failedEmails" => $failedToAdd,
            "alreadyAssigned" => $alreadyAssigned,
            "assignedUsers" => $event->mandatoryToUsers
        ],200);
    }
    /**
     * Store a newly created resource in storage.
     */
    public function storeWithIdentifier(Request $request, $event_id)
    {
        Validator::make(["id"=>$event_id],["id"=>"integer"])->validate();

        $event = $request->user()->events()->find($event_id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        // $validated = $request->validate([
        //     'identifiers' => "required|array",
        //     "identifiers.*" => "required|string"
        //     ]);

        $validator = Validator::make($request->all(),[
            'identifiers' => "required|array",
            "identifiers.*" => "required|string"
        ],[
            'required' =>":attribute mező kitöltése közelező!",
            'identifiers.*.required' =>"üres (:position. sor) mező kitöltése közelező!",
            'array' => ":attribute mezőnek egy listának kell lennie!",
            'string' => ":attribute szövegnek kell lennie!",
        ],[
            'identifiers' => "Egyedi azonosítók",
            'identifiers.*' => ":input (:position. sor)",
        ]);
        $validated = $validator->validated();

        $identifiers = [...$validated["identifiers"]];
        $successfullyAdded = 0;
        $failedToAdd = [];
        $alreadyAssigned = [];

        foreach ($identifiers as $identifier) {

            $user = User::where('identifier',$identifier)->first();

            if (!$user) {
                $failedToAdd[] = $identifier;
                continue;
            }

            if ($event->mandatoryToUsers()->where('identifier',$identifier)->exists()) {
                $successfullyAdded += 1;
                $alreadyAssigned[]=$identifier;
                continue;
            }

            $event->mandatoryToUsers()->attach($user->id);
            $successfullyAdded +=1 ;
        }

        return response()->json(
        [
            "tried" => count($identifiers),
            "success" => $successfullyAdded,
            "failed" => count($identifiers)-$successfullyAdded,
            "failedIdentifiers" => $failedToAdd,
            "alreadyAssigned" => $alreadyAssigned,
            "assignedUsers" => $event->mandatoryToUsers
        ],200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, $event_id)
    {
        Validator::make(["id"=>$event_id],["id"=>"integer"])->validate();

        $event = $request->user()->events()->find($event_id);
        if (!$event) {
            return response()->json(["error" => "Event not found"],404);
        }

        $validated = $request->validate([
            "email" => "required|email"
        ]);

        $user = $event->mandatoryToUsers->where('email',$validated["email"])->first();

        if (!$user) {
            return response()->json(["error" => "No such user is assigned to this event"],404);
        }

        $event->mandatoryToUsers()->detach($user->id);
        $event = $event->fresh();

        return response()->json($event->mandatoryToUsers,200);
    }
}
