<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use App\Models\Homepage;

class HomepageController extends Controller
{
    public function dailyCalorie(Request $request)
    {
        $dailyCalorie = Homepage::dailyCalories($request->user()["user_id"], date('Y-m-d'));
        return response()->json([$dailyCalorie]);

    }
    public function dailyMacros(Request $request)
    {
        $dailyMacros = Homepage::dailyMacros($request->user()["user_id"], date('Y-m-d'));
        return response()->json([ array_map(function ($row) {
            return (array) $row;
        }, $dailyMacros)]);
    }
    public function dailyMeals(Request $request)
    {
        $dailyMeals = Homepage::dailyMeals($request->user()["user_id"], date('Y-m-d'));
        return response()->json(['daily_meals' => array_map(function ($row) {
            return (array) $row;
        }, $dailyMeals)]);
    }
    public function loadExcercises(Request $request)
    {  
        $userId = $request->user()->user_id;

        $plan = Homepage::currentPlanOfUser($userId);

        
        if (!$plan) {
            return response()->json([
                'exercises'    => []
            ], 200);
        }
        $day = (int) $request->input('day', now()->dayOfWeekIso);

        $exercises = Homepage::exercisesOfDay($plan['workout_plan_id'], $day);

        return response()->json($exercises["exercises"], 200);
    }
     public function searchRecipes(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|min:2|max:100'
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'The provided data is incorrect.', 'errors' => $validator->errors()], 400);
        }

        $recipes = Homepage::searchRecipes($request->input('name'), $request->user()->user_id);

        return response()->json($recipes, 200);
    }
    public function addMeal(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'recipe_id' => 'required|integer',
            
            'portion'   => 'nullable|numeric|gt:0|max:99.99'
            
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'The provided data is incorrect.', 'errors' => $validator->errors()], 400);
        }

       
        $userId = $request->user()->user_id;
        $recipeId = $request->input('recipe_id');

        
        if (!Homepage::canChooseRecipe($recipeId, $userId)) {
            return response()->json(['message' => 'Recipe not found.'], 404);
        }

        $mealId = Homepage::addMeal(
            $userId,
            $recipeId,
            now()->format('Y-m-d H:i:s'),
            $request->input('portion', 1)
        );

        return response()->json(['message' => 'The meal was added successfully.', 'meal_id' => $mealId], 201);
    }
      public function addSet(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'exercise_id' => 'required|integer|exists:exercise,exercise_id',
            'reps'        => 'required|integer|between:1,500',
            // workout_set.weight is DECIMAL(6,2), so the largest value is 9999.99
            'weight'      => 'nullable|numeric|min:0|max:9999.99'
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'The provided data is incorrect.', 'errors' => $validator->errors()], 400);
        }

        // The user comes from the token, so the set always goes into
        // the user's own workout.
        $userId = $request->user()->user_id;

        // Today in the app timezone (config/app.php), as in the other endpoints.
        $today = now()->toDateString();

        // One workout per user per day: the first set of the day creates it.
        $workout = Homepage::workoutOfDay($userId, $today);

        $workoutId = $workout
            ? $workout['workout_id']
            : Homepage::createWorkout($userId, $today);

        $setNumber = Homepage::addSet(
            $workoutId,
            $request->input('exercise_id'),
            $request->input('reps'),
            $request->input('weight')
        );

        return response()->json([
            'message'     => 'The set was added successfully.',
            'workout_id'  => $workoutId,
            'exercise_id' => (int) $request->input('exercise_id'),
            'set_number'  => $setNumber
        ], 201);
    }

}
?>