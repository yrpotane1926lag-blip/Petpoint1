<?php

function adoptionQuestions(): array
{
    return [
        'home_type' => ['Home type', ['House' => 'House', 'Apartment' => 'Apartment', 'Condo' => 'Condo'], 73],
        'housing_status' => ['Housing status', ['Own' => 'I own the home', 'Rent' => 'I rent the home', 'Family' => 'I live with family'], 23],
        'household_details' => ['Who lives in your household?', [
            'I live alone', 'Adults only', 'Adults and children', 'Multiple generations',
        ], 500],
        'reason' => ['Why do you want to adopt this pet?', [
            'Companionship for myself', 'A companion for my family', 'A companion for my current pet',
            'To give a shelter pet a permanent home',
        ], 500],
        'pet_experience' => ['Previous pet experience', [
            'This would be my first pet', 'I have cared for dogs', 'I have cared for cats',
            'I have cared for both dogs and cats',
        ], 500],
        'care_plan' => ['Who will handle daily care?', [
            'I will be the primary caregiver', 'I will share care with my household',
            'I will be the primary caregiver with backup help',
        ], 500],
    ];
}

function adoptionQuestionAnswer(array $input, string $field): ?string
{
    [, $options, $otherLimit] = adoptionQuestions()[$field];
    $choice = $input[$field] ?? null;
    if (!is_string($choice)) {
        return null;
    }
    if ($choice === 'Other') {
        $other = $input[$field . '_other'] ?? null;
        if (!is_string($other)) {
            return null;
        }
        $other = trim($other);
        return preg_match('/\A.{1,' . $otherLimit . '}\z/su', $other) ? 'Other: ' . $other : null;
    }
    $allowed = array_is_list($options) ? $options : array_keys($options);
    return in_array($choice, $allowed, true) ? $choice : null;
}
