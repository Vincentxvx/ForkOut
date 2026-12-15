<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PostManagement extends Model
{
    public static function ingredientSearch($searchText)
    {
        return DB::select('SELECT * FROM ingredient WHERE ingredient.name LIKE ? OR ingredient.category LIKE ? LIMIT 20', [$searchText, $searchText]);
    }
    public static function macroNutrients($id){
        return DB::selectOne('SELECT kcal_per_100g as kcal, protein_per_100g as protein, fat_per_100g as fat, carbs_per_100g as carbs FROM ingredient WHERE ingredient.ingredient_id = ?;', [$id]);
    }

    public static function recipe($userId, $name, $description,$path, $prepTime, $nutrients){
        return DB::table('recipe')->insertGetId([
            'user_id'     => $userId,
            'name'        => $name,
            'description' => $description,
            'media_url'   => $path,
            'prep_time'   => $prepTime,
            'created_at'  => now(),
            'status'      => 'Unverified',
            'calorie'     => $nutrients['kcal'],
            'protein'     => $nutrients['protein'],
            'fat'         => $nutrients['fat'],
            'carbs'       => $nutrients['carbs'],
    ]);
    }
    public static function recipe_ingredient($recipeID ,$ingredient_id, $quantity, $unit){
        return DB::insert('INSERT INTO recipe_ingredient (recipe_id, ingredient_id, amount, unit) VALUES (?, ?, ?, ?);',[$recipeID, $ingredient_id, $quantity, $unit]);
    }

    public static function instructionDelete($recipeID){
        return DB::delete('DELETE FROM instruction WHERE recipe_id=?;', [$recipeID]);
    }


    public static function ingredientDelete($recipeID){
        return DB::delete('DELETE FROM recipe_ingredient WHERE recipe_id=?;', [$recipeID]);
    }


    public static function recipeFind($recipeId)
    {
        return DB::table('recipe')
            ->select('recipe_id', 'user_id', 'media_url')
            ->where('recipe_id', $recipeId)
            ->first();
    }
    public static function recipeDelete($recipeId)
    {
        return DB::delete('DELETE FROM recipe WHERE recipe_id = ?', [$recipeId]);
    }

    public static function recipe_instruction($recipeID, $stepNumber, $instruction){
        return DB::insert('INSERT INTO instruction (recipe_id, step_number, instruction) VALUES (?, ?, ?)', [$recipeID, $stepNumber, $instruction]);
    }

    public static function recipeDetails($recipeId)
    {
        return DB::table('recipe')
            ->select('recipe_id', 'user_id', 'name', 'description', 'prep_time', 'media_url', 'status', 'calorie', 'protein', 'fat', 'carbs')
            ->where('recipe_id', $recipeId)
            ->first();
    }

    public static function recipeIngredients($recipeId)
    {
        return DB::select(
            'SELECT ri.ingredient_id, i.name, ri.amount AS quantity, ri.unit
             FROM recipe_ingredient ri
             JOIN ingredient i ON i.ingredient_id = ri.ingredient_id
             WHERE ri.recipe_id = ?',
            [$recipeId]
        );
    }

    public static function recipeInstructions($recipeId)
    {
        return DB::select(
            'SELECT step_number, instruction FROM instruction WHERE recipe_id = ? ORDER BY step_number',
            [$recipeId]
        );
    }

    public static function recipeUpdate($recipeId, $name, $description, $prepTime, $nutrients, $newPath = null)
    {
        $fields = [
            'name'        => $name,
            'description' => $description,
            'prep_time'   => $prepTime,
            'calorie'     => $nutrients['kcal'],
            'protein'     => $nutrients['protein'],
            'fat'         => $nutrients['fat'],
            'carbs'       => $nutrients['carbs'],
        ];

        if ($newPath !== null) {
            $fields['media_url'] = $newPath;
        }

        return DB::table('recipe')->where('recipe_id', $recipeId)->update($fields);
    }
}