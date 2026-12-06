@include('errors.layout', [
    'code' => '503',
    'title' => __('Service temporarily unavailable'),
    'message' => __('The site is undergoing brief maintenance. Please check back in a few moments.'),
])
