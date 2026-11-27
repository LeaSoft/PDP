<?php

return [
    // Ordered professional levels by cumulative number of closed skills across all PDPs of the user
    // You can add or reorder levels as needed. Threshold means: reach at least this many closed skills.
    'levels' => [
        [ 'key' => 'junior',   'title' => 'Junior',   'description' => 'Works with guidance', 'threshold' => 0 ],
        [ 'key' => 'junior_plus', 'title' => 'Strong Junior', 'description' => 'Works on own tasks', 'threshold' => 9 ],
        [ 'key' => 'middle',   'title' => 'Middle',   'description' => 'Works independently', 'threshold' => 19 ],
        [ 'key' => 'senior',   'title' => 'Senior',   'description' => 'Leads the team and quality', 'threshold' => 35 ],
    ],
];
