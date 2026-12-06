@include('errors.layout', [
    'code' => '404',
    'title' => __('Page not found'),
    'message' => __('The page you requested could not be found. It may have been moved, unpublished, or removed.'),
])
