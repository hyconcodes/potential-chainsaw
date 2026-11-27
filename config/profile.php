<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Onboarding options
    |--------------------------------------------------------------------------
    |
    | These are product choices shown as chips and selects during onboarding.
    | They are not priced settings, so they live in config rather than the
    | admin-editable settings table. Keep the labels short for mobile.
    |
    */

    'relationship_goals' => [
        'Long-term',
        'Short-term',
        'Friendship',
        'Still figuring it out',
    ],

    'smoking' => [
        'Never',
        'Socially',
        'Often',
    ],

    'drinking' => [
        'Never',
        'Socially',
        'Often',
    ],

    'interests' => [
        'Music',
        'Afrobeats',
        'Football',
        'Movies',
        'Food',
        'Church',
        'Gaming',
        'Travel',
        'Reading',
        'Fitness',
        'Photography',
        'Fashion',
        'Art',
        'Startups',
        'Podcasts',
        'Volunteering',
    ],

    'traits' => [
        'Adventurous',
        'Ambitious',
        'Calm',
        'Caring',
        'Creative',
        'Extroverted',
        'Funny',
        'Introverted',
        'Loyal',
        'Spontaneous',
    ],

    'languages' => [
        'English',
        'Pidgin',
        'Yoruba',
        'Igbo',
        'Hausa',
        'French',
        'Other',
    ],

    'levels' => [
        '100',
        '200',
        '300',
        '400',
        '500',
        '600',
        'Postgraduate',
    ],

    'height_cm' => [
        'min' => 140,
        'max' => 220,
    ],

    'bio_max' => 300,

    'interests_max' => 8,

    'traits_max' => 8,

    'languages_max' => 5,

    'states' => [
        'Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue',
        'Borno', 'Cross River', 'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu',
        'FCT Abuja', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina',
        'Kebbi', 'Kogi', 'Kwara', 'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo',
        'Osun', 'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara',
    ],

];
