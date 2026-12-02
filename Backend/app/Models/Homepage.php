<?php

namespace App\Models;
use Illuminate\Support\Facades\DB;
class Homepage
{
    public static function dailyCalories($userId, $date)
    {
        $rows = DB::select(
            'SELECT COALESCE(SUM(r.calorie * m.portion), 0) AS daily_calories
             FROM meal m
             JOIN recipe r ON r.recipe_id = m.recipe_id
             WHERE m.user_id = ?
               AND m.`date` >= ?
               AND m.`date` < DATE_ADD(?, INTERVAL 1 DAY)',
            [$userId, $date, $date]
        );

        return (array) $rows[0];
    }
    public static function dailyMacros($userId, $date)
    {
        $rows = DB::select(
            'SELECT COALESCE(SUM(r.fat * m.portion), 0) AS daily_fat, 
                    COALESCE(SUM(r.carbs * m.portion), 0) AS daily_carbohydrate, 
                    COALESCE(SUM(r.protein * m.portion), 0) AS daily_protein
             FROM meal m
             JOIN recipe r ON r.recipe_id = m.recipe_id
             WHERE m.user_id = ?
               AND m.`date` >= ?
               AND m.`date` < DATE_ADD(?, INTERVAL 1 DAY)',
            [$userId, $date, $date]
        );

        return (array) $rows;
    }
    public static function dailyMeals($userId, $date)
    {
        $rows = DB::select(
            'SELECT m.portion, m.date, r.name
             FROM meal m
             JOIN recipe r ON r.recipe_id = m.recipe_id
             WHERE m.user_id = ?
               AND m.`date` >= ?
               AND m.`date` < DATE_ADD(?, INTERVAL 1 DAY)',
            [$userId, $date, $date]
        );

        return (array) $rows;
        
    }
    public static function currentPlanOfUser($userId)
    {
        $rows = DB::select(
            'SELECT workout_plan_id, name, type, difficulty
             FROM workout_plan
             WHERE user_id = ?
             ORDER BY workout_plan_id DESC
             LIMIT 1',
            [$userId]
        );

        return empty($rows) ? null : (array) $rows[0];
    }

    
    public static function exercisesOfDay($workoutPlanId, $day)
    {
        return DB::select(
            'SELECT e.exercise_id, e.name, e.target_muscle, e.equipment,
                    wpe.order_no, wpe.target_sets, wpe.target_reps
             FROM workout_plan_exercise wpe
             JOIN exercise e ON e.exercise_id = wpe.exercise_id
             WHERE wpe.workout_plan_id = ?
               AND wpe.`day` = ?
             ORDER BY wpe.order_no',
            [$workoutPlanId, $day]
        );
    }
     public static function searchRecipes($name, $userId)
    {
        // % and _ are wildcards in LIKE, so they are escaped in the user's text:
        // "100%" then means the text "100%", not "100 followed by anything".
        $pattern = '%' . addcslashes($name, '%_\\') . '%';

        return DB::select(
            'SELECT recipe_id, name, calorie, protein, fat, carbs, media_url
             FROM recipe
             WHERE name LIKE ?
               AND (status = \'PUBLISHED\' OR user_id = ?)
             ORDER BY name
             LIMIT 20',
            [$pattern, $userId]
        );
    }

    // The same rule as in searchRecipes: a published recipe or the user's own.
    // Returns true if the user may log this recipe as a meal.
    public static function canChooseRecipe($recipeId, $userId)
    {
        $rows = DB::select(
            'SELECT recipe_id
             FROM recipe
             WHERE recipe_id = ?
               AND (status = \'PUBLISHED\' OR user_id = ?)',
            [$recipeId, $userId]
        );

        return !empty($rows);
    }
    public static function addMeal($userId, $recipeId, $date, $portion)
    {
        DB::insert(
            'INSERT INTO meal (user_id, recipe_id, `date`, `portion`) VALUES (?, ?, ?, ?)',
            [$userId, $recipeId, $date, $portion]
        );

        return (int) DB::getPdo()->lastInsertId();
    }
    public static function workoutOfDay($userId, $date)
    {
        $rows = DB::select(
            'SELECT workout_id, `date`, duration
             FROM workout
             WHERE user_id = ? AND `date` = ?
             LIMIT 1',
            [$userId, $date]
        );

        return empty($rows) ? null : (array) $rows[0];
    }

    // Creates the user's workout for one day and returns its id.
    public static function createWorkout($userId, $date)
    {
        DB::insert(
            'INSERT INTO workout (user_id, `date`) VALUES (?, ?)',
            [$userId, $date]
        );

        return (int) DB::getPdo()->lastInsertId();
    }

    // Logs one set of an exercise in the workout and returns its set number.
    // The sets of one exercise are numbered 1, 2, 3 ... within the workout.
    public static function addSet($workoutId, $exerciseId, $reps, $weight)
    {
        $rows = DB::select(
            'SELECT COALESCE(MAX(set_number), 0) + 1 AS next_set_number
             FROM workout_set
             WHERE workout_id = ? AND exercise_id = ?',
            [$workoutId, $exerciseId]
        );
        $setNumber = (int) $rows[0]->next_set_number;

        DB::insert(
            'INSERT INTO workout_set (workout_id, exercise_id, set_number, reps, weight)
             VALUES (?, ?, ?, ?, ?)',
            [$workoutId, $exerciseId, $setNumber, $reps, $weight]
        );

        return $setNumber;
    }
    
}