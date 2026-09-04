<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\IngredientResource;
use App\Models\Ingredient;

class RecipeIngredientController extends Controller
{
    public function index()
    {
        return IngredientResource::collection(Ingredient::query()->where('active', true)->orderBy('ingredient_code')->get());
    }
}
