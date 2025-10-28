<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Hook to add the custom meta box
add_action('add_meta_boxes', 'clinic_add_custom_meta_box');

function clinic_add_custom_meta_box() {
    add_meta_box(
        'clinic_meta_box', // ID
        'Email Author', // Title
        'clinic_meta_box_callback', // Callback
        'clinic', // Post Type
        'side', // Context (in sidebar)
        'high' // Priority
    );
}

// Meta box callback function
function clinic_meta_box_callback($post) {
    // Add a nonce field for security
    wp_nonce_field('clinic_send_email_meta_box', 'clinic_meta_box_nonce');

    // Default values for subject and body
    $default_subject = 'Clinic Listing Approval & Subscription Activation';
    $default_body = 'Thank you for listing your clinic with us. We have reviewed your submission and are pleased to inform you that it has been approved. <br/><br/> Please follow <a href="#">this link</a> to purchase your subscription and finalize the approval of your listing on Clinic Key. This will also grant you access to your clinic\'s portal.';

    // Retrieve existing values or use the default ones
    $subject = get_post_meta($post->ID, '_clinic_email_subject', true) ?: $default_subject;
    $body = get_post_meta($post->ID, '_clinic_email_body', true) ?: $default_body;
    $email_sent = get_post_meta($post->ID, '_clinic_email_sent', true);

    // Disable fields if the email has already been sent
    $disabled = ($email_sent == 'yes') ? 'disabled' : '';

    // Show the subject field
    echo '<label for="clinic_subject">Subject:</label>';
    echo '<input type="text" id="clinic_subject" name="clinic_subject" value="' . esc_attr($subject) . '" size="25" style="width:100%;" ' . $disabled . '/>';
    echo '<br><br>';

    // Show the body field (TinyMCE editor)
    if ($disabled) {
        echo '<textarea id="clinic_body" name="clinic_body" style="width:100%;" rows="5" disabled>' . esc_textarea($body) . '</textarea>';
    } else {
        wp_editor($body, 'clinic_body', array(
            'textarea_name' => 'clinic_body',
            'textarea_rows' => 10,
            'editor_class' => 'clinic-editor',
            'media_buttons' => false,
        ));
    }
    echo '<br><br>';

    // If the email has been sent, show a notification
    if ($email_sent == 'yes') {
        echo '<p>Email has already been sent to the author.</p>';
    } else {
        // Add a button with type="button" to avoid form submission
        echo '<button id="clinic_send_email" class="button button-primary" type="button">Send Email</button>';
    }

    // Embed the JavaScript inline
    ?>
    <script>
    jQuery(document).ready(function($) {

        // Handle send email button click
        $('#clinic_send_email').on('click', function(e) {
            e.preventDefault(); // Prevent the default behavior

            var post_id = '<?php echo $post->ID; ?>'; // Pass the post ID to JS
            var nonce = '<?php echo wp_create_nonce('clinic_send_email_nonce'); ?>'; // Nonce for security
            var subject = $('#clinic_subject').val();
            var body = tinyMCE.get('clinic_body').getContent(); // Get TinyMCE content

            if (subject === '' || body === '') {
                alert('Both subject and body fields are required.');
                return;
            }

            $.ajax({
                url: '<?php echo admin_url('admin-ajax.php'); ?>', // This is the URL for admin-ajax.php
                type: 'POST',
                data: {
                    action: 'clinic_send_email', // This action is linked to the PHP function
                    post_id: post_id,
                    nonce: nonce,
                    subject: subject,
                    body: body // Pass the HTML content of TinyMCE editor
                },
                success: function(response) {
                    if (response.success) {
                        alert('Email sent successfully!');
                        location.reload(); // Reload the page to disable the fields and show the notification
                    } else {
                        alert('Email failed to send: ' + response.data); // Show error if not successful
                    }
                },
                error: function() {
                    alert('An error occurred while sending the email.');
                }
            });
        });
    });
    </script>
    <?php
}
// AJAX action to handle sending the email
add_action('wp_ajax_clinic_send_email', 'clinic_send_email_to_author');

function clinic_send_email_to_author() {
    // Check if the nonce is valid
    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'clinic_send_email_nonce')) {
        wp_send_json_error('Invalid nonce.');
    }

    // Get the post ID
    $post_id = intval($_POST['post_id']);
    if (!$post_id) {
        wp_send_json_error('Invalid post ID.');
    }

    // Get the post subject and body
    $subject = sanitize_text_field($_POST['subject']);
    $body = wp_kses_post($_POST['body']); // Keep safe HTML tags (including links)

    // Get the author email
    $author_id = get_post_field('post_author', $post_id);
    $author_email = get_the_author_meta('user_email', $author_id);

    // Check if the subject or body is empty
    if (empty($subject) || empty($body)) {
        wp_send_json_error('Email subject or body cannot be empty.');
    }

    // Send the email to the author
    $headers = array('Content-Type: text/html; charset=UTF-8');
    $sent = wp_mail($author_email, $subject, $body, $headers);

    if ($sent) {
        // Mark the email as sent by saving it in post meta
        update_post_meta($post_id, '_clinic_email_sent', 'yes');
        update_post_meta($post_id, '_clinic_email_subject', $subject); // Save the subject
        update_post_meta($post_id, '_clinic_email_body', $body); // Save the body
        wp_send_json_success('Email sent successfully.');
    } else {
        // Log the error for debugging
        if (WP_DEBUG) {
            error_log('Email failed to send to ' . $author_email . ' for post ID ' . $post_id);
        }
        wp_send_json_error('Failed to send email. Please check your server settings.');
    }
}


// Filter to change the "From" email address
add_filter('wp_mail_from', 'clinic_custom_mail_from');

function clinic_custom_mail_from($original_email_address) {
    // Return the custom email address
    return 'admin@' . $_SERVER['SERVER_NAME']; // Modify 'admin@domain.com' to use the current domain
}

// Filter to change the "From" name
add_filter('wp_mail_from_name', 'clinic_custom_mail_from_name');
function clinic_custom_mail_from_name($original_name) {
    // Return the custom name (e.g., Admin, Site Name)
    return get_bloginfo('name'); // Use the site title as the from name
}

