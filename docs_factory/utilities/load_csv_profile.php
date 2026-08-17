<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $assn_ID = $input['assn_ID'];
    $filePath = "../userfiles/" . $assn_ID . "/Profile_" . $assn_ID . ".csv";

    if (file_exists($filePath)) {
        $csvData = array_map('str_getcsv', file($filePath));
        $header = array_shift($csvData);
        $data = [];

        foreach ($csvData as $row) {
            $data[] = array_combine($header, $row);
        }

        echo json_encode([
            'success' => true,
            'data' => $data
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'No profile found for "' . $assn_ID . '".'
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method.'
    ]);
}
