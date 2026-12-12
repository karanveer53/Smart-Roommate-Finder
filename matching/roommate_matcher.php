<?php

/*
|--------------------------------------------------------------------------
| Smart Roommate Finder
| Roommate Compatibility Matching Algorithm
|--------------------------------------------------------------------------
|
| Weights:
| Location          = 30%
| Budget            = 25%
| Food Preference   = 15%
| Lifestyle         = 15%
| Accommodation    = 15%
|
| Final score = weighted average
| Maximum score = 100
|
*/


function calculateRoommateCompatibility(
    array $my_preferences,
    array $student
): array {


    /* =========================================================
       1. LOCATION SCORE - 30%
    ========================================================= */

    $location_score = 0;

    $my_location = strtolower(
        trim($my_preferences["preferred_location"] ?? "")
    );

    $student_location = strtolower(
        trim($student["preferred_location"] ?? "")
    );


    if (
        $my_location !== "" &&
        $student_location !== ""
    ) {

        if ($my_location === $student_location) {

            $location_score = 100;

        } elseif (
            strpos($student_location, $my_location) !== false ||
            strpos($my_location, $student_location) !== false
        ) {

            $location_score = 70;

        } else {

            $location_score = 0;

        }

    }


    /* =========================================================
       2. BUDGET SCORE - 25%
    ========================================================= */

    $budget_score = 0;

    $my_min = (float) (
        $my_preferences["min_budget"] ?? 0
    );

    $my_max = (float) (
        $my_preferences["max_budget"] ?? 0
    );

    $student_min = (float) (
        $student["min_budget"] ?? 0
    );

    $student_max = (float) (
        $student["max_budget"] ?? 0
    );


    /*
     * Check whether both budget ranges overlap.
     */

    if (
        $my_min <= $student_max &&
        $student_min <= $my_max
    ) {

        $overlap_min = max(
            $my_min,
            $student_min
        );

        $overlap_max = min(
            $my_max,
            $student_max
        );

        $overlap = max(
            0,
            $overlap_max - $overlap_min
        );


        $my_range = max(
            1,
            $my_max - $my_min
        );


        $budget_score = min(
            100,
            ($overlap / $my_range) * 100
        );

    }


    /* =========================================================
       3. FOOD PREFERENCE SCORE - 15%
    ========================================================= */

    $food_score = 0;

    $my_food =
        $my_preferences["food_preference"] ?? "";

    $student_food =
        $student["food_preference"] ?? "";


    if (
        $my_food !== "" &&
        $my_food === $student_food
    ) {

        $food_score = 100;

    } elseif (
        $my_food === "both" ||
        $student_food === "both"
    ) {

        $food_score = 70;

    }


    /* =========================================================
       4. LIFESTYLE SCORE - 15%
    ========================================================= */

    $lifestyle_score = 0;

    $my_lifestyle =
        $my_preferences["lifestyle"] ?? "";

    $student_lifestyle =
        $student["lifestyle"] ?? "";


    if (
        $my_lifestyle !== "" &&
        $my_lifestyle === $student_lifestyle
    ) {

        $lifestyle_score = 100;

    }


    /* =========================================================
       5. ACCOMMODATION SCORE - 15%
    ========================================================= */

    $accommodation_score = 0;

    $my_accommodation =
        $my_preferences["accommodation_type"] ?? "";

    $student_accommodation =
        $student["accommodation_type"] ?? "";


    if (
        $my_accommodation !== "" &&
        $my_accommodation === $student_accommodation
    ) {

        $accommodation_score = 100;

    }


    /* =========================================================
       FINAL WEIGHTED SCORE
    ========================================================= */

    $final_score =

        ($location_score * 0.30) +

        ($budget_score * 0.25) +

        ($food_score * 0.15) +

        ($lifestyle_score * 0.15) +

        ($accommodation_score * 0.15);


    $final_score = round(
        min(100, max(0, $final_score))
    );


    /* =========================================================
       RETURN ALL SCORES
    ========================================================= */

    return [

        "compatibility_score" =>
            $final_score,

        "location_score" =>
            round($location_score),

        "budget_score" =>
            round($budget_score),

        "food_score" =>
            round($food_score),

        "lifestyle_score" =>
            round($lifestyle_score),

        "accommodation_score" =>
            round($accommodation_score)

    ];

}

?>