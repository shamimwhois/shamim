@include('errors.layout', [
    'code' => '500',
    'title' => __('Server error'),
    'message' => __('Something went wrong on our side while completing your request. The issue has been recorded.'),
])
