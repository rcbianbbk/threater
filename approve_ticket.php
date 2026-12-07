<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
session_start();
include_once 'db.php'; // Database connection

if (!theaterIsAdminSession()) {
    header('Location: admin_login.php');
    exit();
}

// Check whether the ticket ID was provided in the URL.
if (!isset($_GET['id'])) {
    echo "Error: Ticket ID (id) is missing in URL!";
    exit();
}

$ticket_id = intval($_GET['id']);
echo "Ticket ID is: " . $ticket_id . "<br>";

// Fetch the booking record.
$stmt = $conn->prepare("SELECT * FROM bookings WHERE id = ?");
$stmt->bind_param("i", $ticket_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0) {
    $booking = $result->fetch_assoc();
    if (theaterBookingIsCancelled($booking)) {
        http_response_code(409);
        echo "This booking has been cancelled and refunded; it cannot be approved.";
        exit();
    }
    echo "Booking record found!<br>";

    // Check which column contains the customer ID.
    $target_user_id = $booking['user_id'] ?? $booking['client_id'] ?? $booking['customer_id'] ?? null;
    echo "Target User ID: " . ($target_user_id ? $target_user_id : "NOT FOUND (NULL)") . "<br>";

    $movie_name = $booking['movie_title'] ?? $booking['movie_name'] ?? $booking['title'] ?? 'Movie';
    echo "Movie Name: " . $movie_name . "<br>";

    if (!$notifications_table_available) {
        echo "<h3 style='color: red;'>Notification storage is unavailable; the notification was not saved.</h3>";
    } elseif (!empty($target_user_id)) {
        // Add a notification for the customer.
        $msg = "Congratulations! The admin approved your ticket for '$movie_name'.";
        $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, message, type, is_read, created_at) VALUES (?, ?, 'ticket_approval', 0, NOW())");
        
        if ($notif_stmt) {
            $notif_stmt->bind_param("is", $target_user_id, $msg);
            if ($notif_stmt->execute()) {
                echo "<h3 style='color: green;'>Success! Notification inserted into database successfully.</h3>";
            } else {
                echo "<h3 style='color: red;'>MySQL Insert Error: " . $conn->error . "</h3>";
            }
        } else {
            echo "<h3 style='color: red;'>Prepare Error: " . $conn->error . "</h3>";
        }
    } else {
        echo "<h3 style='color: red;'>Error: The user_id linked to this ticket was not found in bookings.</h3>";
    }
} else {
    echo "<h3 style='color: red;'>Error: No ticket with ID $ticket_id was found in bookings.</h3>";
}
?>