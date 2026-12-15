<?php

namespace App\Http\Controllers;

use App\Models\PostManagement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;


class PostManagementController extends Controller
{

    public function delete(Request $request){
        $userId= $request->user()->user_id;
        $disk = Storage::disk('public');

        $recipeID = $request->json('recipeId');

        if (empty($recipeID)){
            return response()->json(["response"=>"Please select a recipe"], 400);
        }

        $recipe= PostManagement::recipeFind($recipeID);

        if(empty($recipe)){
            return response()->json(["response"=>"This recipe doesn't exist"],404);
        }

        if ($recipe->user_id!=$userId){
            return response()->json(["response"=>"This recipe doesn't belong to you"], 403);
        }

        try {
            DB::transaction(function () use ($recipeID) {
                PostManagement::instructionDelete($recipeID);
                PostManagement::ingredientDelete($recipeID);
                PostManagement::recipeDelete($recipeID);
            });
        } catch (\Throwable $e) {
            Log::error('Recipe delete failed', ['error' => $e->getMessage()]);
            return response()->json(["response" => "Recipe could not be deleted"], 500);
        }

        $disk->delete($recipe->media_url);

        if ($disk->exists($recipe->media_url)){
            Log::warning('Recipe image not deleted', ['path' => $recipe->media_url]);
        }

        return response()->noContent();

    }

    public function ingredient(Request $request){
        $searchText = $request-> query('searchText'); //I expect a ?searchText=something structure in the URL, (I have realized it's a GET request, not a POST)
        if (empty($searchText)){
            return response()->json([], 200);
        }
        $searchText = "%".$searchText."%";
        $result = PostManagement::ingredientSearch($searchText);
        return response()-> json($result,200);
    }



        /*I expect a data structure like this, but it will require multipart/form-data, not JSON. That way I can get the image for the recipe.
        {
            "name": recipeName,
            "description": description,
            "prep_time": preptime,
            "image": file,
            "ingredients":[
                {
                    "ingredient_id": ID,
                    "quantity":  QUANTITY,
                    "unit" : UNIT
                },
                {
                    "ingredient_id": ID,
                    "quantity":  QUANTITY,
                    "unit" : UNIT
                }
            ],
            "instructions": [
                        {
                            "instruction": "instruction"
                        },
                        {
                            "instruction": "instruction"
                        }
            ]
        }
        In form-data: ingredients[0][ingredient_id], ingredients[0][quantity], instructions[0][instruction], ...
        */

    public function upload(Request $request){
        $userId= $request->user()->user_id;

        $validator = Validator::make($request->all(), $this->recipeRules(true));

        if ($validator->fails()) {
            return response()->json(['response' => 'Invalid recipe data','errors'  => $validator->errors(),], 422);
        }

        $data = $validator->validated();
        $nutrients = $this->calculateNutrients($data['ingredients']);

        $path = $data['image']->store('uploads/recipes', 'public');

        try {
            $recipeID = DB::transaction(function () use ($data, $userId, $path, $nutrients) {
                $recipeID = PostManagement::recipe(
                    $userId, $data['name'], $data['description'] ?? null,
                    $path, $data['prep_time'], $nutrients
                );

                $this->saveIngredientsAndInstructions($recipeID, $data);

                return $recipeID;
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);
            Log::error('Recipe upload failed', ['error' => $e->getMessage()]);
            return response()->json(['response' => 'Recipe upload failed'], 500);
        }

        return response()->json(['response' => 'Recipe created', 'recipe_id' => $recipeID], 201);
    }

    /*
    Returns the recipe in the same structure as the upload expects
    */
    public function show($id){
        $recipe = PostManagement::recipeDetails($id);

        if (empty($recipe)){
            return response()->json(["response" => "This recipe doesn't exist"], 404);
        }

        return response()->json([
            'recipe_id'    => $recipe->recipe_id,
            'user_id'      => $recipe->user_id,
            'name'         => $recipe->name,
            'description'  => $recipe->description,
            'prep_time'    => $recipe->prep_time,
            'status'       => $recipe->status,
            'image_url'    => Storage::url($recipe->media_url),
            'calorie'      => $recipe->calorie,
            'protein'      => $recipe->protein,
            'fat'          => $recipe->fat,
            'carbs'        => $recipe->carbs,
            'ingredients'  => PostManagement::recipeIngredients($id),
            'instructions' => PostManagement::recipeInstructions($id),
        ], 200);
    }

    /*
    Same structure as the upload, but the image is optional:
    if it is sent, it replaces the old one; if not, the old one stays.
    The frontend sends POST with a _method=PUT field, because PHP does not
    read multipart/form-data on a real PUT request.
    */
    public function update(Request $request, $id){
        $userId = $request->user()->user_id;

        $recipe = PostManagement::recipeFind($id);

        if (empty($recipe)){
            return response()->json(["response" => "This recipe doesn't exist"], 404);
        }

        if ($recipe->user_id != $userId){
            return response()->json(["response" => "This recipe doesn't belong to you"], 403);
        }

        $validator = Validator::make($request->all(), $this->recipeRules(false));

        if ($validator->fails()) {
            return response()->json(['response' => 'Invalid recipe data', 'errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $nutrients = $this->calculateNutrients($data['ingredients']);

        $newPath = isset($data['image'])
            ? $data['image']->store('uploads/recipes', 'public')
            : null;

        try {
            DB::transaction(function () use ($id, $data, $nutrients, $newPath) {
                PostManagement::recipeUpdate(
                    $id, $data['name'], $data['description'] ?? null,
                    $data['prep_time'], $nutrients, $newPath
                );

                PostManagement::instructionDelete($id);
                PostManagement::ingredientDelete($id);

                $this->saveIngredientsAndInstructions($id, $data);
            });
        } catch (\Throwable $e) {
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }
            Log::error('Recipe update failed', ['error' => $e->getMessage()]);
            return response()->json(['response' => 'Recipe update failed'], 500);
        }

        if ($newPath) {
            $disk = Storage::disk('public');
            $disk->delete($recipe->media_url);

            if ($disk->exists($recipe->media_url)){
                Log::warning('Old recipe image not deleted', ['path' => $recipe->media_url]);
            }
        }

        return response()->json(['response' => 'Recipe updated', 'recipe_id' => (int) $id], 200);
    }

    private function recipeRules(bool $imageRequired): array
    {
        return [
            'name'        => 'required|string|min:5|max:100',
            'description' => 'nullable|string|max:2000',
            'prep_time'   => 'required|integer|min:1|max:1440',
            'image'       => ($imageRequired ? 'required' : 'nullable') . '|image|mimes:jpg,jpeg,png|max:5120',

            'ingredients'                 => 'required|array|min:1',
            'ingredients.*.ingredient_id' => 'required|integer|distinct|exists:ingredient,ingredient_id',
            'ingredients.*.quantity'      => 'required|numeric|gt:0',
            'ingredients.*.unit'          => 'required|in:g,dkg,kg,ml,cl,dl,l',

            'instructions'               => 'required|array|min:1',
            'instructions.*.instruction' => 'required|string|max:1000',
        ];
    }

    private function calculateNutrients(array $ingredients): array
    {
        $nutrients = array("kcal"=>0, "protein"=>0, "fat"=>0,"carbs"=> 0);

        foreach($ingredients as $ingredient){
            $result = PostManagement::macroNutrients($ingredient['ingredient_id']);
            $multiplier = match ($ingredient['unit']) {
                'g', 'ml'   => 1,
                'dkg', 'cl' => 10,
                'dl'        => 100,
                'kg', 'l'   => 1000,
            };
            $nutrients["kcal"] += $multiplier*$result->kcal/100*$ingredient['quantity'];
            $nutrients["protein"] += $multiplier*$result->protein/100*$ingredient['quantity'];
            $nutrients["fat"] += $multiplier*$result->fat/100*$ingredient['quantity'];
            $nutrients["carbs"] += $multiplier*$result->carbs/100*$ingredient['quantity'];
        }

        return array_map(fn ($value) => round($value, 2), $nutrients);
    }

    private function saveIngredientsAndInstructions($recipeID, array $data): void
    {
        foreach ($data['ingredients'] as $ingredient) {
            PostManagement::recipe_ingredient($recipeID, $ingredient['ingredient_id'], $ingredient['quantity'], $ingredient['unit']);
        }

        foreach (array_values($data['instructions']) as $index => $instruction) {
            PostManagement::recipe_instruction($recipeID, $index + 1, $instruction['instruction']);
        }
    }
}