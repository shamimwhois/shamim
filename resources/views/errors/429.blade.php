@include('errors.layout', [
    'code' => '429',
    'title' => __('Too many requests'),
    'message' => __('You have made too many requests in a short window. Pause for a moment and try again.'),
])
