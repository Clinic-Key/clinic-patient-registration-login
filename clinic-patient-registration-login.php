<?php
/*
 * Plugin Name:       Clinics and patients login and registration
 * Description:       A custom plugin for allowing patient and clinic registration and login via OTP.
 * Version:           1.3.2
 * Requires at least: 5.2
 * Requires PHP:      7.2
 * Author:            Kazmi Webwhiz
 * Author URI:        https://kazmiwebwhiz.com/
 * Text Domain:       clinics-patients-login-registration
 */

 /********** Include files **********/
include plugin_dir_path(__FILE__) . 'email-notifications.php';

 /********** Enqueue CSS and JavaScript **********/

// Enqueue CSS
function patient_registration_login_enqueue_styles() {
    wp_enqueue_style( 'patient-registration-login-style', plugins_url( 'assets/css/patient-registration-login.css', __FILE__ ), array(), '1.3', 'all' );
}
add_action( 'wp_enqueue_scripts', 'patient_registration_login_enqueue_styles' );

// Enqueue JavaScript
function patient_registration_login_enqueue_scripts() {
    wp_enqueue_script( 'patient-registration-login-script', plugins_url( 'assets/js/patient-registration-login.js', __FILE__ ), array( 'jquery' ), '1.3', true );
    wp_localize_script('patient-registration-login-script', 'CK_AJAX', array(
        'ajaxurl'           => admin_url('admin-ajax.php'),
        'nonce_send'        => wp_create_nonce('ck_send_email_otp_nonce'),
        'nonce_verify'      => wp_create_nonce('ck_verify_email_otp_nonce'),
        'msg_generic_ok'    => __('If that email exists, we just sent a verification code.', 'clinics-patients-login-registration'),
        'msg_invalid_email' => __('Please enter a valid email address.', 'clinics-patients-login-registration'),
        'msg_invalid_code'  => __('Invalid or expired code. Please request a new one.', 'clinics-patients-login-registration'),
    ));
}
add_action( 'wp_enqueue_scripts', 'patient_registration_login_enqueue_scripts' );

/********** Start Session **********/

// Start session if not already started
function patient_registration_login_start_session() {
    if ( ! session_id() ) {
        session_start();
    }
}
add_action( 'init', 'patient_registration_login_start_session', 1 );

/********** Database Operations **********/

// Create clinic owners table upon plugin activation
function create_clinic_owners_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'clinic_owners';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        user_id bigint(20) NOT NULL,
        clinic_id bigint(20) NOT NULL,
        clinic_name varchar(255) NOT NULL,
        company_registration_number varchar(255) NOT NULL,
        address text NOT NULL,
        specialties_offered text NOT NULL,
        chosen_language varchar(50) NOT NULL,
        PRIMARY KEY  (id),
        KEY user_id (user_id),
        KEY clinic_id (clinic_id)
    ) $charset_collate;";

    require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
    dbDelta( $sql );
}
register_activation_hook( __FILE__, 'create_clinic_owners_table' );

/********** OTP Generation and Sending **********/

// Generate OTP
function patient_registration_login_generate_otp() {
    $x = rand(100000, 999999);
    $otp_data = array(
        'otp' => $x,
        'expiration_time' => time() + 120
    );
    set_transient('patient_otp_' . $x, $otp_data, 120);
    return $x;
}

// Send OTP Email
function patient_registration_login_send_otp_email($email, $otp) {
    $otp = substr(preg_replace('/\D/', '', (string)$otp), 0, 6);
    $subject = __('Clinic Key OTP', 'clinics-patients-login-registration');
    $message = sprintf(__('Your OTP is: %s', 'clinics-patients-login-registration'), $otp);
    error_log('Sending OTP ' . $otp . ' to email: ' . $email);
    wp_mail($email, $subject, $message);
}


// Set "From" name in email
function custom_wp_mail_from_name( $original_email_from ) {
    return 'Clinic Key';
}
add_filter( 'wp_mail_from_name', 'custom_wp_mail_from_name' );

/********** User Registration Handling **********/

// Handle user registration
function patient_registration_login_handle_registration() {
    if ( isset( $_POST['submit'] ) && isset( $_POST['patient_register_nonce'] ) && wp_verify_nonce( $_POST['patient_register_nonce'], 'patient_register_nonce_action' ) ) {
        $first_name = sanitize_text_field( $_POST['first_name'] );
        $last_name = sanitize_text_field( $_POST['last_name'] );
        $email = sanitize_email( $_POST['email'] );
        $phone_number = sanitize_text_field( $_POST['phone_number'] );
        $phone_number = preg_replace('/\D/', '', $phone_number); // Remove non-digit characters
        $country_code = sanitize_text_field( $_POST['country_code'] );
        $cc_raw    = isset($_POST['country_code']) ? $_POST['country_code'] : '965';
        // keep only digits
        $cc    = preg_replace('/\D/', '', $cc_raw);
        $local = preg_replace('/\D/', '', $phone_number);
        if ($cc && strpos($local, $cc) === 0) {
            $local = substr($local, strlen($cc));
        }
        $phone_number = $local;

        $role = sanitize_text_field( $_POST['role'] );

        $clinic_name = sanitize_text_field( $_POST['clinic_name'] );
        $company_registration_number = sanitize_text_field( $_POST['company_registration_number'] );
        $address = sanitize_text_field( $_POST['address'] );
        $specialties_offered = isset($_POST['specialties_offered']) ? array_map('sanitize_text_field', $_POST['specialties_offered']) : array();

        // Check if the email is already registered
        if ( email_exists( $email ) ) {
            ?>
<script>
document.addEventListener("DOMContentLoaded", function()) {
    var container = document.getElementById('error-message');
    var errorMessage = document.createElement('p');
    errorMessage.textContent =
        '<?php echo esc_js( __('This email address is already registered. Please use a different email.', 'clinics-patients-login-registration') ); ?>';
    errorMessage.classList.add('invalid-email-error-message');
    container.appendChild(errorMessage);
});
</script>
<?php
            return;
        }
    $password = isset($_POST['password']) ? sanitize_text_field($_POST['password']) : '';
    $confirm_password = isset($_POST['confirm_password']) ? sanitize_text_field($_POST['confirm_password']) : '';

if ( empty($password) || empty($confirm_password) ) {
    ?>
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        var container = document.getElementById('error-message');
        var errorMessage = document.createElement('p');
        errorMessage.textContent = '<?php echo esc_js( __('Password fields are required.', 'clinics-patients-login-registration') ); ?>';
        errorMessage.classList.add('password-error-message');
        container.appendChild(errorMessage);
    });
    </script>
    <?php
    return;
}

if ( $password !== $confirm_password ) {
    ?>
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        var container = document.getElementById('error-message');
        var errorMessage = document.createElement('p');
        errorMessage.textContent = '<?php echo esc_js( __('Passwords do not match. Please try again.', 'clinics-patients-login-registration') ); ?>';
        errorMessage.classList.add('password-mismatch-error-message');
        container.appendChild(errorMessage);
    });
    </script>
    <?php
    return;
}

// Optional: Add basic password strength check (e.g., min length)
if ( strlen($password) < 8 ) {
    ?>
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        var container = document.getElementById('error-message');
        var errorMessage = document.createElement('p');
        errorMessage.textContent = '<?php echo esc_js( __('Password must be at least 8 characters long.', 'clinics-patients-login-registration') ); ?>';
        errorMessage.classList.add('password-strength-error-message');
        container.appendChild(errorMessage);
    });
    </script>
    <?php
    return;
}

        // Generate and save OTP
        $otp = patient_registration_login_generate_otp();

        // Send OTP to user's email
        patient_registration_login_send_otp_email($email, $otp);

        // Store user registration data in session for later use
        $_SESSION['patient_registration_data'] = array(
            'first_name' => $first_name,
            'last_name' => $last_name,
            'email' => $email,
            'phone_number' => $phone_number,
            'country_code' => $country_code,
            'role' => $role,
            'clinic_name' => $clinic_name,
            'company_registration_number' => $company_registration_number,
            'address' => $address,
            'specialties_offered' => $specialties_offered,
            'password' => $password
        );

        // Display OTP verification form
        ?>
<script>
document.addEventListener("DOMContentLoaded", function() {
    var submitButton = document.querySelector('.submit_button');
    var patientButton = document.getElementById('btn-patient');
    var clinicButton = document.getElementById('btn-clinic');

    // Hide the submit button and disable the role buttons after OTP is sent
    if (submitButton) {
        submitButton.style.display = 'none';
    }

    if (patientButton) {
        patientButton.disabled = true;
    }

    if (clinicButton) {
        clinicButton.disabled = true;
    }

    // Create OTP verification form dynamically
    var otpForm = document.createElement('form');
    otpForm.id = 'otp-verification-form';
    otpForm.method = 'post';

    var nonceInput = document.createElement('input');
    nonceInput.type = 'hidden';
    nonceInput.name = 'verify_otp_nonce';
    nonceInput.value = '<?php echo wp_create_nonce( "verify_otp_nonce_action" ); ?>';
    otpForm.appendChild(nonceInput);

    otpForm.innerHTML += '<p><label for="otp"><?php echo esc_js( __("Enter OTP:", "clinics-patients-login-registration") ); ?></label><input type="text" name="otp" required></p>';
    otpForm.innerHTML += '<input type="submit" name="verify_otp" value="<?php echo esc_js( __("Verify OTP", "clinics-patients-login-registration") ); ?>">';
    otpForm.innerHTML += '<p id="timer"><?php echo esc_js( __("Time remaining:", "clinics-patients-login-registration") ); ?> 02:00</p>';

    var container = document.getElementById('otp-verification-container');
    if (otpForm && container) {
        container.appendChild(otpForm);
        container.style.display = 'block'; // Make sure the OTP form is visible
    }

    // OTP countdown timer
    var timeLeft = 120; // 2 minutes
    var timerElement = document.getElementById('timer');
    if (timerElement) {
        var countdown = setInterval(function() {
            var minutes = Math.floor(timeLeft / 60);
            var seconds = timeLeft % 60;

            timerElement.innerHTML = '<?php echo esc_js( __("Time remaining:", "clinics-patients-login-registration") ); ?> ' +
                (minutes < 10 ? '0' : '') + minutes + ':' + (seconds < 10 ? '0' : '') + seconds;

            timeLeft--;

            if (timeLeft < 0) {
                clearInterval(countdown);
                timerElement.innerHTML = '<?php echo esc_js( __("Time\'s up! Please refresh the page to resend OTP.", "clinics-patients-login-registration") ); ?>';
            }
        }, 1000);
    }
});

</script>

<?php
    } elseif ( isset( $_POST['verify_otp'] ) && isset( $_POST['otp'] ) && isset( $_POST['verify_otp_nonce'] ) && wp_verify_nonce( $_POST['verify_otp_nonce'], 'verify_otp_nonce_action' ) ) {
        $entered_otp = sanitize_text_field( $_POST['otp'] );
        $otp_data = get_transient('patient_otp_' . $entered_otp);

        if ($otp_data && $entered_otp == $otp_data['otp'] && $otp_data['expiration_time'] >= time()) {
            $first_name = $_SESSION['patient_registration_data']['first_name'];
            $last_name = $_SESSION['patient_registration_data']['last_name'];
            $email = $_SESSION['patient_registration_data']['email'];
            $password = $_SESSION['patient_registration_data']['password'];
            $phone_number = $_SESSION['patient_registration_data']['phone_number'];
            $phone_number = preg_replace('/\D/', '', $phone_number); // Remove non-digits
            $country_code = $_SESSION['patient_registration_data']['country_code'];
	        $country_code = preg_replace('/\D/', '', $country_code); // Remove non-digits,
            $role = $_SESSION['patient_registration_data']['role'];

            $clinic_name = $_SESSION['patient_registration_data']['clinic_name'];
            $company_registration_number = $_SESSION['patient_registration_data']['company_registration_number'];
            $address = $_SESSION['patient_registration_data']['address'];
            $specialties_offered = $_SESSION['patient_registration_data']['specialties_offered'];

            $username = sanitize_user( str_replace( '@', '_', $email ) );
            // $password = wp_generate_password();
            $user_id = wp_create_user( $username, $password, $email );

            if ( ! is_wp_error( $user_id ) ) {
                update_user_meta( $user_id, 'first_name', $first_name );
                update_user_meta( $user_id, 'last_name', $last_name );
                update_user_meta( $user_id, 'client_phone_number', $phone_number );
                update_user_meta( $user_id, 'phone_country_code', $country_code );

                if ($role === 'clinic') {
                    $user_role = 'clinic_owner';
                    update_user_meta($user_id, 'account_status', 'pending');
                    
                    // Store additional clinic owner data in the custom table
                    global $wpdb;
                    $wpdb->insert(
                        $wpdb->prefix . 'clinic_owners',
                        array(
                            'user_id' => $user_id,
                            'clinic_name' => $clinic_name,
                            'company_registration_number' => $company_registration_number,
                            'address' => $address,
                            'specialties_offered' => implode(', ', $specialties_offered)
                        )
                    );

                    // Send admin notification
                    send_admin_notification($email, $_SESSION['patient_registration_data']);
                    // Send registration notification to clinic owner
                    send_registration_notification($email);
                } else {
                    $user_role = 'patient';
                }

                wp_update_user( array( 'ID' => $user_id, 'role' => $user_role ) );

                if ($user_role === 'clinic_owner') {
                    echo '<script>alert("' . esc_js( __('Your account is under pending review. We will notify you via email once your account is approved.', 'clinics-patients-login-registration') ) . '");</script>';

                } else {
                    $credentials = array(
                        'user_login'    => $username,
                        'user_password' => $password,
                        'remember'      => true
                    );
                    $user = wp_signon( $credentials, true );

                    // wp_redirect( home_url() );
                    wp_redirect(get_site_url() . '/patient-dashboard/');
                    exit;
                }
            } else {
                echo '<p class="error">' . esc_html( __('Error creating user account. Please try again.', 'clinics-patients-login-registration') ) . '</p>';
            }
        } else {
            ?>
<script>
document.addEventListener("DOMContentLoaded", function() {
    var container = document.getElementById('error-message');
    var errorMessage = document.createElement('p');
    errorMessage.textContent =
        '<?php echo esc_js( __('Invalid OTP or OTP has expired. Please try again.', 'clinics-patients-login-registration') ); ?>';
    errorMessage.classList.add('otp-error-message');
    container.appendChild(errorMessage);
});
</script>
<?php
        }
    }
}
add_action( 'init', 'patient_registration_login_handle_registration' );

/********** User Login Handling **********/

// Handle user login
function patient_registration_login_handle_login() {
    if ( isset( $_POST['send_otp_login'] ) && isset( $_POST['login_email'] ) && isset( $_POST['login_role'] ) && isset( $_POST['login_password'] ) ) {
        $email = sanitize_email( $_POST['login_email'] );
        $role = sanitize_text_field( $_POST['login_role'] );
        $password = sanitize_text_field( $_POST['login_password'] );

        $user = get_user_by( 'email', $email );

        if ( $user && in_array($role === 'clinic' ? 'clinic_owner' : 'patient', $user->roles) ) {
            if ($role === 'clinic' && get_user_meta($user->ID, 'account_status', true) === 'pending') {
                ?>
<script>
document.addEventListener("DOMContentLoaded", function() {
    var container = document.getElementById('signin-error-message');
    var errorMessage = document.createElement('p');
    errorMessage.textContent =
        '<?php echo esc_js( __('Your account is under pending review. We will notify you via email once your account is approved.', 'clinics-patients-login-registration') ); ?>';
    errorMessage.classList.add('signin-error-message');
    container.appendChild(errorMessage);
});
</script>
<?php
                return;
            }

            if ( !wp_check_password( $password, $user->data->user_pass, $user->ID ) ) {
                ?>
                <script>
                document.addEventListener("DOMContentLoaded", function() {
                    var container = document.getElementById('signin-error-message');
                    var errorMessage = document.createElement('p');
                    errorMessage.textContent = '<?php echo esc_js( __('Incorrect password. Please try again.', 'clinics-patients-login-registration') ); ?>';
                    errorMessage.classList.add('signin-error-message');
                    container.appendChild(errorMessage);
                });
                </script>
                <?php
                return;
            }

            $otp = patient_registration_login_generate_otp();
            patient_registration_login_send_otp_email( $email, $otp );

            $_SESSION['login_otp'] = array(
                'otp' => $otp,
                'expiration_time' => time() + 120 // Set expiration time to 2 minutes from now
            );
            $_SESSION['login_email'] = $email;
            $_SESSION['login_role'] = $role;

            ?>
<script>
document.addEventListener("DOMContentLoaded", function() {
    var submitButton = document.querySelector('.submit_button');

    if (submitButton) {
        submitButton.style.display = 'none';
        // document.getElementById('btn-patient').disabled = true;
        // document.getElementById('btn-clinic').disabled = true;
    }

    var otpForm = document.createElement('form');
    otpForm.id = 'otp-verification-form';
    otpForm.method = 'post';

    var nonceInput = document.createElement('input');
    nonceInput.type = 'hidden';
    nonceInput.name = 'verify_login_otp_nonce';
    nonceInput.value = '<?php echo wp_create_nonce( 'verify_login_otp_nonce_action' ); ?>';
    otpForm.appendChild(nonceInput);

    otpForm.innerHTML +=
        '<p><label for="otp"><?php echo esc_js( __('Enter OTP:', 'clinics-patients-login-registration') ); ?></label><input type="text" name="otp" required></p>';
    otpForm.innerHTML +=
        '<input type="submit" name="verify_login_otp" value="<?php echo esc_js( __('Validate & Login', 'clinics-patients-login-registration') ); ?>">';
    otpForm.innerHTML +=
        '<p id="timer"><?php echo esc_js( __('Time remaining:', 'clinics-patients-login-registration') ); ?> 02:00</p>';


    var container = document.getElementById('otp-signin-verification-container');
    if (otpForm && container) {
        container.appendChild(otpForm);
    }

    var timeLeft = 120; // 2 minutes
    var timerElement = document.getElementById('timer');

    var countdown = setInterval(function() {
        var minutes = Math.floor(timeLeft / 60);
        var seconds = timeLeft % 60;

        timerElement.innerHTML =
            '<?php echo esc_js( __('Time remaining:', 'clinics-patients-login-registration') ); ?> ' + (
                minutes < 10 ? '0' : '') + minutes + ':' + (seconds < 10 ? '0' : '') + seconds;


        timeLeft--;

        if (timeLeft < 0) {
            clearInterval(countdown);
            timerElement.innerHTML =
                '<?php echo esc_js( __('Time\'s up! Please refresh the page to resend OTP.', 'clinics-patients-login-registration') ); ?>';

        }
    }, 1000);
});
</script>
<?php
        } else {
            ?>
<script>
document.addEventListener("DOMContentLoaded", function() {
    var container = document.getElementById('signin-error-message');
    var errorMessage = document.createElement('p');
    errorMessage.textContent =
        '<?php echo esc_js( __('Invalid email or role. Please try again.', 'clinics-patients-login-registration') ); ?>';

    errorMessage.classList.add('signin-error-message');
    container.appendChild(errorMessage);
});
</script>
<?php
        }
    } elseif ( isset( $_POST['verify_login_otp'] ) && isset( $_POST['otp'] ) && isset( $_POST['verify_login_otp_nonce'] ) && wp_verify_nonce( $_POST['verify_login_otp_nonce'], 'verify_login_otp_nonce_action' ) ) {
        $entered_otp = sanitize_text_field( $_POST['otp'] );
        $stored_otp_data = isset( $_SESSION['login_otp'] ) ? $_SESSION['login_otp'] : null;
        $stored_otp = isset( $stored_otp_data['otp'] ) ? $stored_otp_data['otp'] : null;
        $expiration_time = isset( $stored_otp_data['expiration_time'] ) ? $stored_otp_data['expiration_time'] : null;
        $stored_email = isset( $_SESSION['login_email'] ) ? $_SESSION['login_email'] : null;
        $stored_role = isset( $_SESSION['login_role'] ) ? $_SESSION['login_role'] : null;

        if ( $stored_otp && $entered_otp == $stored_otp && $expiration_time && $expiration_time >= time() && $stored_email && $stored_role ) {
            $user = get_user_by( 'email', $stored_email );
if ( in_array( $stored_role === 'clinic' ? 'clinic_owner' : 'patient', $user->roles ) ) {
    if ($stored_role === 'clinic' && get_user_meta($user->ID, 'account_status', true) === 'pending') {
        ?>
<script>
document.addEventListener("DOMContentLoaded", function() {
    var container = document.getElementById('signin-error-message');
    var errorMessage = document.createElement('p');
    errorMessage.textContent =
        '<?php echo esc_js( __('Your account is under pending review. We will notify you via email once your account is approved.', 'clinics-patients-login-registration') ); ?>';
    errorMessage.classList.add('signin-error-message');
    container.appendChild(errorMessage);
});
</script>
<?php
        return;
    }
    wp_set_auth_cookie( $user->ID, true );
    // Conditional redirect based on role
    if ($stored_role === 'clinic') {
        wp_redirect(get_site_url() . '/clinic-dashboard/');
    } else {
        wp_redirect(get_site_url() . '/patient-dashboard/');
    }
    exit;
} else {
    ?>
<script>
document.addEventListener("DOMContentLoaded", function() {
    var container = document.getElementById('signin-error-message');
    var errorMessage = document.createElement('p');
    errorMessage.textContent =
        '<?php echo esc_js( __('Role mismatch. Please try again.', 'clinics-patients-login-registration') ); ?>';
    errorMessage.classList.add('signin-role-error-message');
    container.appendChild(errorMessage);
});
</script>
<?php
}
        } else {
            ?>
<script>
document.addEventListener("DOMContentLoaded", function() {
    var container = document.getElementById('signin-error-message');
    var errorMessage = document.createElement('p');
    errorMessage.textContent =
        '<?php echo esc_js( __('Invalid OTP or OTP has expired. Please try again.', 'clinics-patients-login-registration') ); ?>';

    errorMessage.classList.add('signin-otp-error-message');
    container.appendChild(errorMessage);
});
</script>
<?php
        }
    }
}
add_action( 'init', 'patient_registration_login_handle_login' );

/********** Shortcodes for Forms **********/

// Shortcode for patient registration form
function patient_registration_login_patient_registration_form_shortcode() {
    // Fetch the admin setting for the registration/login option
    $registration_login_option = get_option('clinic_registration_login_option', 'both');

    ob_start();
    $first_name = isset($_POST['first_name']) ? sanitize_text_field($_POST['first_name']) : '';
    $last_name = isset($_POST['last_name']) ? sanitize_text_field($_POST['last_name']) : '';
    $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
    // Existing:
    $password = isset($_POST['password']) ? sanitize_text_field($_POST['password']) : '';

    // Add this line right after:
    $confirm_password = isset($_POST['confirm_password']) ? sanitize_text_field($_POST['confirm_password']) : '';
    $phone_number = isset($_POST['phone_number']) ? sanitize_text_field($_POST['phone_number']) : '';
    $phone_number = preg_replace('/\D/', '', $phone_number); // Remove non-digit characters
    $role = isset($_POST['role']) ? sanitize_text_field($_POST['role']) : '';
    $clinic_name = isset($_POST['clinic_name']) ? sanitize_text_field($_POST['clinic_name']) : '';
    $company_registration_number = isset($_POST['company_registration_number']) ? sanitize_text_field($_POST['company_registration_number']) : '';
    $address = isset($_POST['address']) ? sanitize_text_field($_POST['address']) : '';
    $specialties_offered = isset($_POST['specialties_offered']) ? array_map('sanitize_text_field', $_POST['specialties_offered']) : array();

    $response = wp_remote_get('https://restcountries.com/v3.1/all?fields=name,idd');
$options = '';
if (!is_wp_error($response)) {
    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);
    usort($data, function($a, $b) {
        return strcmp($a['name']['common'], $b['name']['common']);
    });
    foreach ($data as $country) {
        $name = $country['name']['common'];
        $root = $country['idd']['root'] ?? '';
        $suffixes = $country['idd']['suffixes'] ?? [];
        if ($root) {
            if (empty($suffixes)) {
                $code = $root;
                $selected = ($code == '+965') ? ' selected' : '';
                $options .= '<option value="' . esc_attr($code) . '"' . $selected . '>' . esc_html($code) . ' - ' . esc_html($name) . '</option>';
            } else {
                foreach ($suffixes as $suffix) {
                    $code = $root . $suffix;
                    $selected = ($code == '+965') ? ' selected' : '';
                    $options .= '<option value="' . esc_attr($code) . '"' . $selected . '>' . esc_html($code) . ' - ' . esc_html($name) . '</option>';
                }
            }
        }
    }
} else {
    $options = '<option value="+965" selected>+965 - Kuwait</option>'; // Fallback
}
error_log('Country code options generated: ' . $options);
    ?>

    <div class="role-selection-buttons" style="display: flex; width: 100%;">
        <?php if (in_array($registration_login_option, ['patient', 'both'])) : ?>
            <button type="button" id="btn-patient" class="role-btn" style="width: 50%;" onclick="selectRole('patient')"><?php _e('Patient', 'clinics-patients-login-registration'); ?></button>
        <?php endif; ?>
        
        <?php if (in_array($registration_login_option, ['clinic', 'both'])) : ?>
            <button type="button" id="btn-clinic" class="role-btn" style="width: 50%;" onclick="selectRole('clinic')"><?php _e('Clinic', 'clinics-patients-login-registration'); ?></button>
        <?php endif; ?>
    </div>

    <div id="loader" style="display:none;">
        <div class="spinner"></div>
    </div>

    <form id="patient-registration-form" method="post">
        <input type="hidden" name="patient_register_nonce" value="<?php echo wp_create_nonce('patient_register_nonce_action'); ?>">
        <input type="hidden" name="role" id="role" value="<?php echo esc_attr($role); ?>">

        <div class="col-3 input-effect">
            <input class="effect-17" type="text" name="first_name" value="<?php echo esc_attr($first_name); ?>" required>
            <label><?php _e('First Name', 'clinics-patients-login-registration'); ?></label>
            <span class="focus-border"></span>
        </div>

        <div class="col-3 input-effect">
            <input class="effect-17" type="text" name="last_name" value="<?php echo esc_attr($last_name); ?>" required>
            <label><?php _e('Last Name', 'clinics-patients-login-registration'); ?></label>
            <span class="focus-border"></span>
        </div>

        <!-- <div class="col-3 input-effect">
            <input class="effect-17 phone-number" type="text" name="phone_number" value="<?php echo esc_attr($phone_number); ?>" required inputmode="numeric" pattern="[0-9]*" oninput="this.value = this.value.replace(/[^0-9]/g, '');">
            <label></label>
            <span class="focus-border"></span>
        </div> -->

        <!-- <div class="col-3 input-effect phone-group">
    <span class="country-code">+965</span>
    <input class="effect-17 phone-number" type="tel" name="phone_number" value="<?php echo esc_attr($phone_number); ?>" required inputmode="numeric" pattern="\d{8}" maxlength="8" oninput="this.value = this.value.replace(/[^0-9]/g, '');">
    <label></label>
    <span class="focus-border"></span>
</div> -->

<div class="col-3 input-effect phone-group">
    <div class="country-selector-wrapper">
        <button type="button" class="country-selector-button">
            <span class="selected-flag">🇺🇸</span>
            <span class="selected-code">+1</span>
            <span class="dropdown-arrow">▼</span>
        </button>
        <div class="country-dropdown"></div>
    </div>
    <select class="country-code" name="country_code">
        <?php echo $options; ?>
    </select>
    <input class="effect-17 phone-number" id="phone-number-field" type="tel" name="phone_number" value="<?php echo esc_attr($phone_number); ?>" required inputmode="numeric">
    <label id="phone-label"><?php _e('Phone Number', 'clinics-patients-login-registration'); ?></label>
    <span class="focus-border"></span>
</div>

        <div class="col-3 input-effect">
            <input class="effect-17" type="email" name="email" value="<?php echo esc_attr($email); ?>" required>
            <label><?php _e('Email Address', 'clinics-patients-login-registration'); ?></label>
            <span class="focus-border"></span>
        </div>

        <!-- <div class="col-3 input-effect"> -->
        <div class="col-3 input-effect password-container">
  <input class="effect-17 setting-password" type="password" id="password" name="password" value="<?php echo esc_attr($password); ?>" required>
  <label><?php _e('Password', 'clinics-patients-login-registration'); ?></label>
  <span class="focus-border"></span>

  <button type="button" class="ck-toggle-pass" data-target="#password" aria-label="Show password" aria-pressed="false" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer;">
  <svg class="ck-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display: block;">
                    <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"/>
                    <circle cx="12" cy="12" r="3"/>
                </svg>
                <svg class="ck-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display: none;">
                    <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a21.77 21.77 0 0 1 5.06-5.94"/>
                    <path d="M1 1l22 22"/>
                    <path d="M10.58 10.58a3 3 0 1 0 4.24 4.24"/>
                    <path d="M9.88 4.24A10.94 10.94 0 0 1 12 5c7 0 11 7 11 7a21.77 21.77 0 0 1-3.17 4.33"/>
                </svg>
  </button>
</div>

        <!-- </div> -->

        <div class="col-3 input-effect  password-container">
        <input class="effect-17 setting-password" type="password" name="confirm_password" value="<?php echo esc_attr($confirm_password); ?>" required>
            <button type="button" class="ck-toggle-pass" data-target="#confirm_password" aria-label="Show password" aria-pressed="false" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer;">
                <svg class="ck-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display: block;">
                    <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"/>
                    <circle cx="12" cy="12" r="3"/>
                </svg>
                <svg class="ck-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display: none;">
                    <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a21.77 21.77 0 0 1 5.06-5.94"/>
                    <path d="M1 1l22 22"/>
                    <path d="M10.58 10.58a3 3 0 1 0 4.24 4.24"/>
                    <path d="M9.88 4.24A10.94 10.94 0 0 1 12 5c7 0 11 7 11 7a21.77 21.77 0 0 1-3.17 4.33"/>
                </svg>
            </button>
            <label><?php _e('Confirm Password', 'clinics-patients-login-registration'); ?></label>
            <span class="focus-border"></span>
        </div>

        <div class="col-3 input-effect clinic-owner-field" style="display: none;">
            <input class="effect-17" type="text" name="clinic_name" value="<?php echo esc_attr($clinic_name); ?>">
            <label><?php _e('Name of the Clinic', 'clinics-patients-login-registration'); ?></label>
            <span class="focus-border"></span>
        </div>

        <div class="col-3 input-effect clinic-owner-field" style="display: none;">
            <input class="effect-17" type="text" name="company_registration_number" value="<?php echo esc_attr($company_registration_number); ?>">
            <label><?php _e('Company Registration Number', 'clinics-patients-login-registration'); ?></label>
            <span class="focus-border"></span>
        </div>

        <div class="col-3 input-effect clinic-owner-field" style="display: none;">
            <input class="effect-17" type="text" name="address" value="<?php echo esc_attr($address); ?>">
            <label><?php _e('Address', 'clinics-patients-login-registration'); ?></label>
            <span class="focus-border"></span>
        </div>

        <div class="col-3 input-effect clinic-owner-field" style="display: none;">
            <label><?php _e('Specialties Offered', 'clinics-patients-login-registration'); ?></label>
            <select id="specialties-offered" name="specialties_offered[]" multiple>
                <?php
                $current_language = pll_current_language();
                $terms = get_terms(array(
                    'taxonomy' => 'specialty',
                    'hide_empty' => false,
                    'lang' => $current_language,
                ));
                foreach ($terms as $term) {
                    $selected = in_array($term->name, $specialties_offered) ? 'selected' : '';
                    echo '<option value="' . esc_attr($term->name) . '" ' . $selected . '>' . esc_html($term->name) . '</option>';
                }
                ?>
            </select>
            <small
            class="specialty-select-message"><?php _e('Select multiple options by holding down the Ctrl (Windows) or Command (Mac) key.', 'clinics-patients-login-registration'); ?></small>
        <div id="selected-specialties"></div>
        <span class="focus-border"></span>
        </div>

        <input type="submit" name="submit" value="<?php _e('Send OTP', 'clinics-patients-login-registration'); ?>" class="submit_button">
        <div id="otp-verification-container"></div>
        
        <div id="error-message"></div>
    </form>


    <script>
document.addEventListener('DOMContentLoaded', function () {
    const phoneLabel  = document.querySelector('#phone-label');
    const phoneInput  = document.querySelector('#phone-number-field');
    const lang = (document.documentElement.lang || '').toLowerCase();
  const dir  = (document.documentElement.dir  || '').toLowerCase();
  const isRTL = dir === 'rtl' || lang ==='ar';

  document.querySelectorAll('.ck-toggle-pass').forEach(btn => {
    btn.classList.toggle('ck-eye-rtl', isRTL);
  }); 

  if (isRTL) {
    phoneLabel.style.setProperty('font-weight', '700')
    phoneInput.style.direction = 'rtl';   // text starts from right
    phoneInput.style.textAlign = 'right';
  } else {
    phoneInput.style.direction = 'ltr';
    phoneInput.style.textAlign = 'left';
    }
  

  // ----------s Password show/hide (delegated) ----------
  document.addEventListener('click', function (e) {
    const btn = e.target.closest('.ck-toggle-pass');
    if (!btn) return;

    // Prefer data-target; fall back to input in same wrapper
    let field = btn.dataset.target ? document.querySelector(btn.dataset.target) : null;
    if (!field) {
      const wrap = btn.closest('.password-container') || btn.parentElement;
      field = wrap && wrap.querySelector('input[type="password"], input[type="text"]');
    }
    if (!field) return;

    const show = field.type === 'password';
    field.type = show ? 'text' : 'password';

    const eye = btn.querySelector('.ck-eye');
    const eyeOff = btn.querySelector('.ck-eye-off');
    if (eye) eye.style.display = show ? 'none' : 'block';
    if (eyeOff) eyeOff.style.display = show ? 'block' : 'none';
    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
  });

  // ---------- Specialties chips ----------
  const specialtiesSelect = document.getElementById('specialties-offered');
  const selectedSpecialtiesContainer = document.getElementById('selected-specialties');

  function updateSelectedSpecialties() {
    if (!specialtiesSelect || !selectedSpecialtiesContainer) return;
    selectedSpecialtiesContainer.textContent = '';
    Array.from(specialtiesSelect.selectedOptions).forEach(function (option) {
      const chip = document.createElement('div');
      chip.classList.add('chip');
      chip.textContent = option.textContent;
      selectedSpecialtiesContainer.appendChild(chip);
    });
  }
  if (specialtiesSelect) {
    specialtiesSelect.addEventListener('change', updateSelectedSpecialties);
    updateSelectedSpecialties();
  }

  // ---------- Floating labels for .effect-17 ----------
  const inputs = document.querySelectorAll('.effect-17');
  inputs.forEach(function (input) {
    function checkContent() {
      if (input.value.trim() !== '') {
        input.classList.add('has-content');
      } else {
        input.classList.remove('has-content');
      }
    }
    input.addEventListener('input', checkContent);
    input.addEventListener('blur', checkContent);
    checkContent();
  });

  // ---------- Phone + country code custom dropdown ----------
  const phoneGroup  = document.querySelector('.phone-group');
  const countryCode = document.querySelector('.country-code'); // <select>
  const wrapper     = document.querySelector('.country-selector-wrapper');
  const button      = document.querySelector('.country-selector-button');
  const dropdown    = document.querySelector('.country-dropdown');

  if (isRTL) {
    dropdown.style.right = '0';
    dropdown.style.left = 'auto';
} else {
    dropdown.style.left = '0';
    dropdown.style.right = 'auto';
}

// Map dial codes to flag emoji.
// For NANP area codes like +1201, +1713, etc. we fall back to 🇺🇸 unless explicitly listed.
const countryFlags = {
  '+93':'🇦🇫', '+355':'🇦🇱', '+213':'🇩🇿', '+1684':'🇦🇸', '+376':'🇦🇩', '+244':'🇦🇴', '+1264':'🇦🇮',
  '+1268':'🇦🇬', '+54':'🇦🇷', '+374':'🇦🇲', '+297':'🇦🇼', '+61':'🇦🇺', '+43':'🇦🇹', '+994':'🇦🇿',
  '+1242':'🇧🇸', '+973':'🇧🇭', '+880':'🇧🇩', '+1246':'🇧🇧', '+375':'🇧🇾', '+32':'🇧🇪', '+501':'🇧🇿',
  '+229':'🇧🇯', '+1441':'🇧🇲', '+975':'🇧🇹', '+591':'🇧🇴', '+387':'🇧🇦', '+267':'🇧🇼', '+47':'🇧🇻',
  '+55':'🇧🇷', '+246':'🇮🇴', '+1284':'🇻🇬', '+673':'🇧🇳', '+359':'🇧🇬', '+226':'🇧🇫', '+257':'🇧🇮',
  '+855':'🇰🇭', '+237':'🇨🇲', '+1':'🇨🇦', '+238':'🇨🇻', '+599':'🇧🇶', '+1345':'🇰🇾', '+236':'🇨🇫',
  '+235':'🇹🇩', '+56':'🇨🇱', '+86':'🇨🇳', '+57':'🇨🇴', '+269':'🇰🇲', '+682':'🇨🇰', '+506':'🇨🇷',
  '+385':'🇭🇷', '+53':'🇨🇺', '+357':'🇨🇾', '+420':'🇨🇿', '+243':'🇨🇩', '+45':'🇩🇰', '+253':'🇩🇯',
  '+1767':'🇩🇲', '+1809':'🇩🇴', '+1829':'🇩🇴', '+1849':'🇩🇴', '+593':'🇪🇨', '+20':'🇪🇬', '+503':'🇸🇻',
  '+240':'🇬🇶', '+291':'🇪🇷', '+372':'🇪🇪', '+268':'🇸🇿', '+251':'🇪🇹', '+500':'🇫🇰', '+298':'🇫🇴',
  '+679':'🇫🇯', '+358':'🇫🇮', '+33':'🇫🇷', '+594':'🇬🇫', '+689':'🇵🇫', '+262':'🇷🇪', '+241':'🇬🇦',
  '+220':'🇬🇲', '+995':'🇬🇪', '+49':'🇩🇪', '+233':'🇬🇭', '+350':'🇬🇮', '+30':'🇬🇷', '+299':'🇬🇱',
  '+1473':'🇬🇩', '+590':'🇬🇵', '+1671':'🇬🇺', '+502':'🇬🇹', '+44':'🇬🇧', '+224':'🇬🇳', '+245':'🇬🇼',
  '+592':'🇬🇾', '+509':'🇭🇹', '+504':'🇭🇳', '+852':'🇭🇰', '+36':'🇭🇺', '+354':'🇮🇸', '+91':'🇮🇳',
  '+62':'🇮🇩', '+98':'🇮🇷', '+964':'🇮🇶', '+353':'🇮🇪', '+972':'🇮🇱', '+39':'🇮🇹', '+225':'🇨🇮',
  '+1876':'🇯🇲', '+1658':'🇯🇲', '+81':'🇯🇵', '+962':'🇯🇴', '+76':'🇰🇿', '+77':'🇰🇿', '+254':'🇰🇪',
  '+686':'🇰🇮', '+383':'🇽🇰', '+965':'🇰🇼', '+996':'🇰🇬', '+856':'🇱🇦', '+371':'🇱🇻', '+961':'🇱🇧',
  '+266':'🇱🇸', '+231':'🇱🇷', '+218':'🇱🇾', '+423':'🇱🇮', '+370':'🇱🇹', '+352':'🇱🇺', '+853':'🇲🇴',
  '+261':'🇲🇬', '+265':'🇲🇼', '+60':'🇲🇾', '+960':'🇲🇻', '+223':'🇲🇱', '+356':'🇲🇹', '+692':'🇲🇭',
  '+596':'🇲🇶', '+222':'🇲🇷', '+230':'🇲🇺', '+52':'🇲🇽', '+691':'🇫🇲', '+373':'🇲🇩', '+377':'🇲🇨',
  '+976':'🇲🇳', '+382':'🇲🇪', '+1664':'🇲🇸', '+212':'🇲🇦', '+258':'🇲🇿', '+95':'🇲🇲', '+264':'🇳🇦',
  '+674':'🇳🇷', '+977':'🇳🇵', '+31':'🇳🇱', '+687':'🇳🇨', '+64':'🇳🇿', '+505':'🇳🇮', '+227':'🇳🇪',
  '+234':'🇳🇬', '+683':'🇳🇺', '+672':'🇳🇫', '+850':'🇰🇵', '+389':'🇲🇰', '+1670':'🇲🇵', '+47':'🇳🇴',
  '+968':'🇴🇲', '+92':'🇵🇰', '+680':'🇵🇼', '+970':'🇵🇸', '+507':'🇵🇦', '+675':'🇵🇬', '+595':'🇵🇾',
  '+51':'🇵🇪', '+63':'🇵🇭', '+48':'🇵🇱', '+351':'🇵🇹', '+1787':'🇵🇷', '+1939':'🇵🇷', '+974':'🇶🇦',
  '+242':'🇨🇬', '+40':'🇷🇴', '+73':'🇷🇺', '+74':'🇷🇺', '+75':'🇷🇺', '+78':'🇷🇺', '+79':'🇷🇺',
  '+250':'🇷🇼', '+381':'🇷🇸', '+221':'🇸🇳', '+966':'🇸🇦', '+248':'🇸🇨', '+232':'🇸🇱', '+65':'🇸🇬',
  '+1721':'🇸🇽', '+421':'🇸🇰', '+386':'🇸🇮', '+677':'🇸🇧', '+252':'🇸🇴', '+27':'🇿🇦', '+82':'🇰🇷',
  '+211':'🇸🇸', '+34':'🇪🇸', '+94':'🇱🇰', '+249':'🇸🇩', '+597':'🇸🇷', '+4779':'🇸🇯', '+46':'🇸🇪',
  '+41':'🇨🇭', '+963':'🇸🇾', '+239':'🇸🇹', '+886':'🇹🇼', '+992':'🇹🇯', '+255':'🇹🇿', '+66':'🇹🇭',
  '+670':'🇹🇱', '+228':'🇹🇬', '+690':'🇹🇰', '+676':'🇹🇴', '+1868':'🇹🇹', '+216':'🇹🇳', '+90':'🇹🇷',
  '+993':'🇹🇲', '+1649':'🇹🇨', '+688':'🇹🇻', '+256':'🇺🇬', '+380':'🇺🇦', '+971':'🇦🇪', '+598':'🇺🇾',
  '+998':'🇺🇿', '+678':'🇻🇺', '+3906698':'🇻🇦', '+379':'🇻🇦', '+58':'🇻🇪', '+84':'🇻🇳', '+681':'🇼🇫',
  '+2125288':'🇪🇭', '+2125289':'🇪🇭', '+967':'🇾🇪', '+260':'🇿🇲', '+263':'🇿🇼', '+35818':'🇦🇽'
};

// Fallback helper if you need it:
const getFlag = (dial) => countryFlags[dial] || (dial.startsWith('+1') ? '🇺🇸' : '🌐');


  function buildEl(tag, className, text) {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text != null) el.textContent = text;
    return el;
  }

  // Populate dropdown from <select> options (no innerHTML)
  function populateDropdown() {
    if (!dropdown || !countryCode) return;

    dropdown.textContent = '';
    const options = countryCode.querySelectorAll('option');
    options.forEach((option) => {
      const code = option.value;
      const text = option.textContent;
      const flag = countryFlags[code] || '🌐';

      const item = buildEl('div', 'country-dropdown-item');
      if (option.selected) item.classList.add('selected');
      item.dataset.code = code;
      item.dataset.flag = flag;

      const flagEl = buildEl('span', 'flag', flag);

      const info = buildEl('div', 'country-info');
      const nameEl = buildEl('span', 'country-name', String(text).replace(/\s*\([^)]*\)/, ''));
      const dialEl = buildEl('span', 'country-dial-code', code);
      info.appendChild(nameEl);
      info.appendChild(dialEl);

      item.appendChild(flagEl);
      item.appendChild(info);

      item.addEventListener('click', () => selectCountry(code, flag));
      dropdown.appendChild(item);
    });
  }

  function selectCountry(code, flag) {
    if (!countryCode) return;
    countryCode.value = code;

    if (button) {
      const flagSpan = button.querySelector('.selected-flag');
      const codeSpan = button.querySelector('.selected-code');
      if (flagSpan) flagSpan.textContent = flag || '🌐';
      if (codeSpan) codeSpan.textContent = code || '';
    }

    if (dropdown) {
      dropdown.querySelectorAll('.country-dropdown-item').forEach((item) => {
        item.classList.toggle('selected', item.dataset.code === code);
      });
    }

    closeDropdown();

    // Trigger native change for any listeners
    const event = new Event('change', { bubbles: true });
    countryCode.dispatchEvent(event);
  }

  function toggleDropdown(e) {
    e.preventDefault();
    e.stopPropagation();
    if (wrapper) wrapper.classList.toggle('active');
  }

  function closeDropdown() {
    if (wrapper) wrapper.classList.remove('active');
  }

  function initializeCustomDropdown() {
    if (!button || !dropdown || !countryCode) return;

    populateDropdown();

    // Initial button text
    const selectedOption = countryCode.options[countryCode.selectedIndex];
    if (selectedOption) {
      const code = selectedOption.value;
      const flag = countryFlags[code] || '🌐';
      const flagSpan = button.querySelector('.selected-flag');
      const codeSpan = button.querySelector('.selected-code');
      if (flagSpan) flagSpan.textContent = flag;
      if (codeSpan) codeSpan.textContent = code;
    }

    // Button click handler
    button.addEventListener('click', toggleDropdown);

    // Close on outside click
    document.addEventListener('click', (e) => {
      if (wrapper && !wrapper.contains(e.target)) closeDropdown();
    });

    // Close on Escape
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') closeDropdown();
    });
  }

  // Prefix show/hide
  function showPrefix() {
    if (countryCode) countryCode.style.display = 'block';
    if (phoneInput) phoneInput.style.paddingLeft = '70px';
    if (phoneLabel) phoneLabel.style.left = '0px';
  }
  function hidePrefix() {
    if (countryCode) countryCode.style.display = 'none';
    if (phoneInput) phoneInput.style.paddingLeft = '0px';
    if (phoneLabel) phoneLabel.style.left = '0px';
  }

  // show on input focus
phoneInput.addEventListener('focus', () => {
  phoneGroup.classList.add('show-country');
  phoneLabel.classList.add('input-active-label');
});

[wrapper, countryCode].forEach(el => {
  if (!el) return;
  el.addEventListener('mousedown', e => {
    e.preventDefault();      // prevent the blur
    phoneInput.focus();      // ensure input keeps focus
  });
});

phoneGroup.addEventListener('mousedown', e => {
  if (e.target === phoneGroup) {       // click on the parent itself
    phoneInput.blur();
    phoneGroup.classList.remove('show-country');
    phoneLabel.classList.remove('input-active-label');
  }
});

phoneInput.addEventListener('blur', () => {
  setTimeout(() => {
    if (!phoneGroup.contains(document.activeElement)&& phoneInput.value.trim() === '') {
      phoneGroup.classList.remove('show-country');
      phoneLabel.classList.remove('input-active-label');
    }
  }, 0);
});

  // Initial state
  if (phoneInput && phoneGroup) {
    if (phoneInput.value.trim() !== '') {
      phoneGroup.classList.add('has-content');
      showPrefix();
    } else {
      phoneGroup.classList.remove('has-content');
      hidePrefix();
    }

    // Input changes
    phoneInput.addEventListener('input', function () {
      if (phoneInput.value.trim() !== '') {
        phoneGroup.classList.add('has-content');
        showPrefix();
      } else {
        phoneGroup.classList.remove('has-content');
        if (document.activeElement !== phoneInput && document.activeElement !== countryCode) {
          hidePrefix();
        }
      }
    });

    // Focus handling on the container
    phoneGroup.addEventListener('focusin', showPrefix);
    phoneGroup.addEventListener('focusout', function () {
      setTimeout(() => {
        if (!phoneGroup.contains(document.activeElement) && phoneInput.value.trim() === '') {
          hidePrefix();
        }
      }, 0);
    });
  }

  // Focus input after selecting country code
  if (countryCode && phoneInput) {
    countryCode.addEventListener('change', function () {
      phoneInput.focus();
    });
  }

  // Init dropdown
  initializeCustomDropdown();
});
</script>

    <script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('patient-registration-form');
    var roleInput = document.getElementById('role');
    var patientButton = document.getElementById('btn-patient');
    var clinicButton = document.getElementById('btn-clinic');
    var clinicFields = document.querySelectorAll('.clinic-owner-field');
    var adminSetting = '<?php echo esc_js(get_option('clinic_registration_login_option', 'both')); ?>';
    var loader = document.getElementById('loader');

    // Set initial role and add selected class
    if (adminSetting === 'patient') {
        roleInput.value = 'patient';
        if (patientButton) {
            patientButton.classList.add('selected');
            toggleFields('patient');
        }
    } else if (adminSetting === 'clinic') {
        roleInput.value = 'clinic';
        if (clinicButton) {
            clinicButton.classList.add('selected');
            toggleFields('clinic');
        }
    }

    // Ensure the role is set when clicking a button
    function selectRole(role) {
        document.querySelectorAll('.role-btn').forEach(function(btn) {
            btn.classList.remove('selected');
        });
        var button = document.getElementById('btn-' + role);
        if (button) button.classList.add('selected');
        roleInput.value = role;
        toggleFields(role);
    }

    // Show or hide clinic-specific fields based on the role
    function toggleFields(role) {
        if (role === 'clinic') {
            clinicFields.forEach(function(field) {
                field.style.display = 'block';
                field.querySelectorAll('input, textarea, select').forEach(function(input) {
                    input.setAttribute('required', 'required');
                });
            });
        } else {
            clinicFields.forEach(function(field) {
                field.style.display = 'none';
                field.querySelectorAll('input, textarea, select').forEach(function(input) {
                    input.removeAttribute('required');
                });
            });
        }
    }

    // Attach event listeners to the buttons
    if (patientButton) {
        patientButton.addEventListener('click', function() {
            selectRole('patient');
        });
    }

    if (clinicButton) {
        clinicButton.addEventListener('click', function() {
            selectRole('clinic');
        });
    }

    
    // Ensure the form is submitted with the correct role and show loader
    form.addEventListener('submit', function(event) {
        if (!roleInput.value) {
            event.preventDefault();
            alert('<?php _e('Please select a role.', 'clinics-patients-login-registration'); ?>');
        } else {
            if (loader) {
                loader.style.display = 'block'; // Show loader when the form is submitted
            }
        }
    });

    // Adjust button widths based on admin setting
    function adjustButtonWidth() {
        if (adminSetting === 'patient' && patientButton) {
            patientButton.style.width = '100%';
            if (clinicButton) clinicButton.style.display = 'none';
        } else if (adminSetting === 'clinic' && clinicButton) {
            clinicButton.style.width = '100%';
            if (patientButton) patientButton.style.display = 'none';
        } else {
            if (patientButton) {
                patientButton.style.width = '50%';
                patientButton.style.display = 'block';
            }
            if (clinicButton) {
                clinicButton.style.width = '50%';
                clinicButton.style.display = 'block';
            }
        }
    }

    // Ensure the adjustment happens after the page has fully loaded
    window.addEventListener('load', function() {
        adjustButtonWidth();
    });
});
</script>


    <style>
    .specialty-select-message {
        font-size: 11px;
    }

    .chip {
        display: inline-block;
        padding: 0.15em 0.8em;
        margin: 0.25em;
        background-color: #051385;
        color: white;
        border-radius: 1em;
        font-size: 12px;
    }

    #loader {
        display: none;
        position: fixed;
        z-index: 999;
        left: 50%;
        top: 50%;
        transform: translate(-50%, -50%);
    }

    .spinner {
        border: 8px solid #f3f3f3;
        border-top: 8px solid #06C0D8;
        border-radius: 50%;
        width: 60px;
        height: 60px;
        animation: spin 1s linear infinite;
    }

    @keyframes spin {
        0% {
            transform: rotate(0deg);
        }

        100% {
            transform: rotate(360deg);
        }
    }

    .role-btn.selected {
        background-color: #0073aa;
        color: white;
    }

    .invalid-phone-error-message{
                margin: 20px;
                background-color: #ffebee;
                color: #c62828;
                padding: 10px;
                border: 1px solid #ef9a9a;
                border-radius: 4px;
                margin-bottom: 15px;
                text-align: center;
                font-size: 14px;
            }
            .password-error-message,
.password-mismatch-error-message,
.password-strength-error-message {
    margin: 20px;
    background-color: #ffebee;
    color: #c62828;
    padding: 10px;
    border: 1px solid #ef9a9a;
    border-radius: 4px;
    margin-bottom: 15px;
    text-align: center;
    font-size: 14px;
}

.password-container{
                position: relative;
            }
            .ck-toggle-pass {
            position: relative;
            padding: 0;
            margin: 0;
            width: 24px;
            height: 24px;
        }
        .ck-eye, .ck-eye-off {
            width: 20px;
            height: 20px;
            color: #333;
        }
        .ck-toggle-pass.ck-eye-rtl{
            left: 12px !important;
            right: auto !important;
        }
        /* Phone group styles */
/* Phone group styles */
.phone-group {
    display: flex;
    align-items: center;
    position: relative;
}

/* Phone group container */
.phone-group {
    display: flex;
    align-items: center;
    gap: 10px;
    position: relative;
    padding: 0 0;
}

.country-selector-wrapper { display: none; }

/* Country selector button - styled to match the screenshot */
.country-selector-button {
    display: flex;
    align-items: center;
    gap: 5px;
    padding: 8px 8px;
    background: #f8f9fa !important;
    border: 1px solid #e0e0e0 !important;
    border-radius: 8px !important;
    cursor: pointer !important;
    font-family: "Lato", Arial, sans-serif !important;
    font-size: 16px !important;
    color: #333 !important;
    transition: all 0.2s ease;
    min-width: 80px;
    height: 39px;
}

.country-selector-button:hover {
    background: #f0f0f0 !important;
    border-color: #d0d0d0 !important;
}

.country-selector-button:focus {
    outline: none;
    border-color: #3399FF;
    box-shadow: 0 0 0 3px rgba(51, 153, 255, 0.1);
}

.country-selector-button .selected-flag {
    font-size: 20px;
}

.country-selector-button .selected-code {
    font-weight: 500;
    color: #333;
}

.country-selector-button .dropdown-arrow {
    margin-left: auto;
    font-size: 10px;
    color: #666;
    transition: transform 0.2s ease;
}

.country-selector-wrapper.active .dropdown-arrow {
    transform: rotate(180deg);
}

/* Hidden native select */
.country-code {
    display: none !important;
}

/* Country dropdown - modal style */
.country-dropdown {
    position: absolute;
    top: calc(100% + 8px);
    left: 0;
    width: 320px;
    max-height: 320px;
    overflow-y: auto;
    background: white;
    border: 1px solid #e0e0e0;
    border-radius: 12px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
    z-index: 1000;
    opacity: 0;
    visibility: hidden;
    transform: translateY(-10px);
    transition: all 0.3s ease;
}

/* show ONLY while the input is focused (class toggled via JS) */
.phone-group.show-country .country-selector-wrapper { display: block; }


.country-selector-wrapper.active .country-dropdown {
    opacity: 1;
    visibility: visible;
    transform: translateY(0);
}

/* Country dropdown items */
.country-dropdown-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    cursor: pointer;
    font-family: "Lato", Arial, sans-serif;
    font-size: 15px;
    color: #333;
    transition: background 0.15s ease;
    border-bottom: 1px solid #f5f5f5;
}

.country-dropdown-item:last-child {
    border-bottom: none;
}

.country-dropdown-item:hover {
    background: #f8f9fa;
}

.country-dropdown-item.selected {
    background: #e8f4ff;
}

.country-dropdown-item .flag {
    font-size: 20px;
    width: 24px;
    text-align: center;
}

.country-dropdown-item .country-info {
    flex: 1;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.country-dropdown-item .country-name {
    font-weight: 400;
}

.country-dropdown-item .country-dial-code {
    color: #666;
    font-weight: 500;
}

/* Phone input container */
.phone-input-container {
    flex: 1;
    position: relative;
}

/* Phone number input */
.phone-group .effect-17 {
    width: 100%;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    outline: none;
    background: #f8f9fa;
    padding: 8px 16px;
    font: 16px / 24px "Lato", Arial, sans-serif;
    color: #333 !important;
    transition: all 0.3s ease;
}

.effect-17.phone-number{
    padding-left: 5px;
}

.phone-group .effect-17:focus {
    background: white;
    /* border-color: #3399FF; */
    box-shadow: 0 0 0 3px rgba(51, 153, 255, 0.1);
    border: 1px solid #e0e0e0 !important;
    border-radius: 8px !important;
    outline: none;
    background: #f8f9fa !important;
    color: #333 !important;
    transition: all 0.3s ease;
}

.phone-group .effect-17::placeholder {
    color: #999;
}

/* Phone label - floating label */
/* .phone-group #phone-label {
    position: absolute;
    left: 16px;
    top: 50%;
    transform: translateY(-50%);
    font: 16px/24px "Lato", Arial, sans-serif;
    color: #999;
    pointer-events: none;
    transition: all 0.3s ease;
    background: white;
    padding: 0 4px;
} */

/* Label when focused or has content */
.phone-group .effect-17:focus ~ #phone-label,
.phone-group .effect-17:not(:placeholder-shown) ~ #phone-label {
    color: black;
    font-weight: 600;
}

/* Focus border - not needed with this design but keeping for compatibility */
.phone-group .focus-border {
    display: none;
}

/* Scrollbar styling for dropdown */
.country-dropdown::-webkit-scrollbar {
    width: 6px;
}

.country-dropdown::-webkit-scrollbar-track {
    background: #f5f5f5;
    border-radius: 0 12px 12px 0;
}

.country-dropdown::-webkit-scrollbar-thumb {
    background: #ccc;
    border-radius: 3px;
}

.country-dropdown::-webkit-scrollbar-thumb:hover {
    background: #999;
}

.input-active-label{
    top: -10px !important;
    left: 12px;
    font-size: 12px;
    font-weight: 500;
    transform: translateY(-55%);
    color: #3399FF !important;
}

.phone-number.has-content{
    border: 1px solid #e0e0e0 !important;
    background: #f8f9fa !important;
}

/* Responsive design */
@media (max-width: 768px) {
    .phone-group {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }
    
    .country-selector-button {
        width: 100%;
        justify-content: space-between;
    }
    
    .country-dropdown {
        width: 100%;
        max-height: 240px;
    }
}

@media (max-width: 480px) {
    .country-dropdown {
        max-height: 200px;
    }
    
    .country-dropdown-item {
        padding: 12px 14px;
        font-size: 14px;
    }
}
    </style>

    <?php
    return ob_get_clean();
}
add_shortcode('patient_registration_form', 'patient_registration_login_patient_registration_form_shortcode');

// Handle "Forgot password" submit: send reset link
/* =========================
   OTP helpers for reset-by-email
   ========================= */

function ck_generate_6d_otp() {
    return random_int(100000, 999999);
}

function ck_reset_otp_key($email) {
    return 'ck_reset_otp_' . hash('sha256', strtolower(trim($email)));
}

function ck_store_reset_otp($email, $otp, $ttl = 600) { // 10 minutes
    set_transient(
        ck_reset_otp_key($email),
        array('otp' => (string)$otp, 'exp' => time() + $ttl),
        $ttl
    );
}

function ck_get_reset_otp($email) {
    return get_transient( ck_reset_otp_key($email) );
}

function ck_clear_reset_otp($email) {
    delete_transient( ck_reset_otp_key($email) );
}

/**
 * Print a flash message into #signin-error-message (your form already has this)
 * and optionally switch UI (front-end JS) from email form to OTP form.
 */
// REPLACE your ck_login_flash() with this
function ck_login_flash($msg, $email_for_otp = '', $show_otp = false) { ?>
    <script>
    (function () {
      document.addEventListener('DOMContentLoaded', function () {
        var c = document.getElementById('signin-error-message');
        if (c) {
          c.innerHTML = '';
          var p = document.createElement('p');
          p.className = 'signin-error-message';
          p.textContent = <?php echo json_encode($msg); ?>;
          c.appendChild(p);
        }
  
        <?php if ($show_otp): ?>
        // queue the target email so the UI can flip after reload
        window.CK_PendingOTPEmail = <?php echo json_encode($email_for_otp); ?>;
        try { localStorage.setItem('ck_pending_otp_email', window.CK_PendingOTPEmail || ''); } catch (e) {}
  
        // if function is already available, flip immediately
        if (typeof window.CK_ShowOTPForEmail === 'function') {
          window.CK_ShowOTPForEmail(window.CK_PendingOTPEmail);
        }
        <?php endif; ?>
      });
    })();
    </script>
  <?php }

/* =========================
 * AJAX: send email OTP (no page refresh)
 * ========================= */
add_action('wp_ajax_ck_send_email_otp', 'ck_ajax_send_email_otp');
add_action('wp_ajax_nopriv_ck_send_email_otp', 'ck_ajax_send_email_otp');
function ck_ajax_send_email_otp() {
    check_ajax_referer('ck_send_email_otp_nonce', 'security');
    $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
    if ( !is_email($email) ) {
        wp_send_json_error(array('message' => __('Please enter a valid email address.', 'clinics-patients-login-registration')));
    }
    $user = get_user_by('email', $email);
    if ( !$user ) {
        wp_send_json_error(array('message' => __('Email not found.', 'clinics-patients-login-registration')));
    }
    // Create & store 6-digit OTP
    $otp = ck_generate_6d_otp();
    ck_store_reset_otp($email, $otp);
    // Email the OTP
    $subject = __('Your password reset code', 'clinics-patients-login-registration');
    $message = sprintf(
        __('Use this code to continue: %s (valid for 10 minutes)', 'clinics-patients-login-registration'),
        $otp
    );
    wp_mail($email, $subject, $message);
    wp_send_json_success(array(
        'message' => __('A verification code has been sent to your email.', 'clinics-patients-login-registration'), // Non-generic, since we checked user exists
        'email' => $email,
        'showOTP' => true,
    ));
}

/* =========================
 * AJAX: verify email OTP (no page refresh)
 * On success, return the WP reset URL to redirect client-side.
 * ========================= */
add_action('wp_ajax_ck_verify_email_otp', 'ck_ajax_verify_email_otp');
add_action('wp_ajax_nopriv_ck_verify_email_otp', 'ck_ajax_verify_email_otp');
function ck_ajax_verify_email_otp() {
    check_ajax_referer('ck_verify_email_otp_nonce', 'security');

    $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
    $code  = isset($_POST['code'])  ? preg_replace('/\D/', '', (string)$_POST['code']) : '';

    if ( !is_email($email) || strlen($code) !== 6 ) {
        wp_send_json_error(array('message' => __('Invalid code or email.', 'clinics-patients-login-registration')));
    }

    $data = ck_get_reset_otp($email);
    if ( ! $data || empty($data['otp']) || empty($data['exp']) || time() > (int)$data['exp'] || $code !== (string)$data['otp'] ) {
        wp_send_json_error(array('message' => __('Invalid or expired code. Please request a new one.', 'clinics-patients-login-registration')));
    }

    // Code OK — clear it and create WP reset key
    ck_clear_reset_otp($email);

    $user = get_user_by('email', $email);
    if ( ! $user ) {
        wp_send_json_error(array('message' => __('Something went wrong. Please try again.', 'clinics-patients-login-registration')));
    }

    $key = get_password_reset_key($user);
    if ( is_wp_error($key) ) {
        wp_send_json_error(array('message' => __('Could not continue. Please try again later.', 'clinics-patients-login-registration')));
    }

    // Build default WordPress reset URL
    $rp_url = add_query_arg(array(
        'action' => 'rp',
        'key'    => $key,
        'login'  => rawurlencode($user->user_login),
    ), wp_login_url());

    wp_send_json_success(array(
        'redirect' => $rp_url,
        'message'  => __('Code verified. Redirecting…', 'clinics-patients-login-registration'),
    ));
}


// helper to print a flash message into the login error container your form already uses
function ck_inline_flash($container_id, $text) {
    ?>
    <script>
    document.addEventListener("DOMContentLoaded", function() {
      var c = document.getElementById('<?php echo esc_js($container_id); ?>');
      if (!c) return;
      var p = document.createElement('p');
      p.textContent = '<?php echo esc_js($text); ?>';
      p.className = 'signin-error-message';
      c.innerHTML = '';
      c.appendChild(p);
    });
    </script>
    <?php
}

// Shortcode for user login form
function patient_registration_login_user_login_form_shortcode() {
    // Fetch the admin setting for the registration/login option
    $registration_login_option = get_option('clinic_registration_login_option', 'both');

    ob_start();
    $email = isset( $_POST['login_email'] ) ? sanitize_email( $_POST['login_email'] ) : '';
    $role = isset( $_POST['login_role'] ) ? sanitize_text_field( $_POST['login_role'] ) : '';

    
    ?>

    <div class="role-selection-buttons" style="display: flex; width: 100%;">
        <?php if (in_array($registration_login_option, ['patient', 'both'])) : ?>
            <button type="button" id="btn-login-patient" class="role-btn" style="width: 50%;" onclick="selectLoginRole('patient')"><?php _e('Patient', 'clinics-patients-login-registration'); ?></button>
        <?php endif; ?>
        
        <?php if (in_array($registration_login_option, ['clinic', 'both'])) : ?>
            <button type="button" id="btn-login-clinic" class="role-btn" style="width: 50%;" onclick="selectLoginRole('clinic')"><?php _e('Clinic', 'clinics-patients-login-registration'); ?></button>
        <?php endif; ?>
    </div>

    <form id="user-login-form" method="post">
        <input type="hidden" name="login_role" id="login_role" value="<?php echo esc_attr($role); ?>">
        <p><input type="email" name="login_email" placeholder="<?php _e('Email', 'clinics-patients-login-registration'); ?>" value="<?php echo esc_attr($email); ?>" required></p>
        <p class="password-container"><input type="password" name="login_password" id="clinic_login_password" placeholder="<?php _e('Password', 'clinics-patients-login-registration'); ?>" required>
        <button type="button" class="ck-toggle-pass" data-target="#login_password" aria-label="Show password" aria-pressed="false" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer;">
                <svg class="ck-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display: block;">
                    <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"/>
                    <circle cx="12" cy="12" r="3"/>
                </svg>
                <svg class="ck-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display: none;">
                    <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a21.77 21.77 0 0 1 5.06-5.94"/>
                    <path d="M1 1l22 22"/>
                    <path d="M10.58 10.58a3 3 0 1 0 4.24 4.24"/>
                    <path d="M9.88 4.24A10.94 10.94 0 0 1 12 5c7 0 11 7 11 7a21.77 21.77 0 0 1-3.17 4.33"/>
                </svg>
            </button>
    </p>
        <!-- <input type="submit" name="send_otp_login" value="" class="submit_button"> -->
        <div class="login-actions">
        <p class="ck-login-actions" style="display:flex; align-items:center; gap:12px; justify-content:space-between; margin-top:12px;">
        <input type="submit" name="send_otp_login" value="<?php _e('Send OTP', 'clinics-patients-login-registration'); ?>" class="submit_button">
        <div class="forgot-passsword">
        <a href="#" id="ck-forgot-link" class="ck-forgot-link" style="font-size:14px;"><?php _e('Forgot password', 'clinics-patients-login-registration'); ?></a><span class="question-mark">?</span>
        </div>
        </p>
        </div>
        <div id="otp-signin-verification-container"></div>
        <!-- <div id="signin-error-message"></div> -->
    </form>

<!-- Forgot: ask for email -->
<form id="ck-forgot-form" method="post" style="display:none;margin-top:10px;">
  <p><input type="email" name="ck_forgot_email" placeholder="<?php _e('Enter your account email','clinics-patients-login-registration'); ?>" required></p>
  <p style="display:flex;gap:10px;">
    <button type="submit" class="submit_button"><?php _e('Send verification code','clinics-patients-login-registration'); ?></button>
    <button type="button" id="ck-forgot-cancel" class="button"><?php _e('Cancel','clinics-patients-login-registration'); ?></button>
  </p>
</form>

<form id="ck-verify-otp-form" method="post" style="display:none;margin-top:10px;">
  <input type="hidden" id="ck_verify_email" value="">
  <p><input type="text" name="ck_email_otp" inputmode="numeric" maxlength="6" placeholder="<?php _e('Enter 6-digit code','clinics-patients-login-registration'); ?>" required></p>
  <p style="display:flex;gap:10px;">
    <button type="submit" class="submit_button"><?php _e('Verify & continue','clinics-patients-login-registration'); ?></button>
    <button type="button" class="button" id="ck-resend-code"><?php _e('Resend code','clinics-patients-login-registration'); ?></button>
  </p>
</form>

<div id="signin-error-message"></div>

    <script>
   document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('user-login-form');
    const actions   = form.querySelector('.ck-login-actions');
    const loginForm   = form.querySelector('.user-login-form');
    const forgotLnk = document.getElementById('ck-forgot-link');
  const forgotForm = document.getElementById('ck-forgot-form');
  const verifyFrm = document.getElementById('ck-verify-otp-form');
  const cancelBtn = document.getElementById('ck-forgot-cancel');
  const emailRow  = form.querySelector('input[name="login_email"]').closest('p');
  const passRow   = form.querySelector('input[name="login_password"]').closest('p');
  const roleInput = document.getElementById('login_role'); // keep role as-is

    var loginRoleInput = document.getElementById('login_role');
    var patientButton = document.getElementById('btn-login-patient');
    var clinicButton = document.getElementById('btn-login-clinic');
    const questionMark   = document.querySelector('.question-mark');
    const forgotPassword   = document.querySelector('.forgot-passsword');
    const lang = (document.documentElement.lang || '').toLowerCase();
  const dir  = (document.documentElement.dir  || '').toLowerCase();
  const isRTL = dir === 'rtl' || lang.startsWith('ar');

  document.querySelectorAll('.ck-toggle-pass').forEach(btn => {
    btn.classList.toggle('ck-eye-rtl', isRTL);
  });

  if(document.documentElement.lang === 'ar') forgotPassword.style.flexDirection = "row-reverse";

    function hideLoginFields() {
    if (emailRow) emailRow.style.display = 'none';
    if (passRow)  passRow.style.display  = 'none';
    if (actions)  actions.style.display  = 'none';
  }
  function showLoginFields() {
    if (emailRow) emailRow.style.display = '';
    if (passRow)  passRow.style.display  = '';
    if (actions)  actions.style.display  = 'flex';
  }

  if (forgotLnk) {
    forgotLnk.addEventListener('click', function (e) {
      e.preventDefault();
      hideLoginFields();
      if (forgotForm) forgotForm.style.display = 'block';
    });
  }
  if (cancelBtn) {
    cancelBtn.addEventListener('click', function () {
      if (forgotForm) forgotForm.style.display = 'none';
      if (verifyFrm) verifyFrm.style.display = 'none';
      showLoginFields();
    });
  }

  // Helper so backend can switch UI after sending OTP
  window.CK_ShowOTPForEmail = function (email) {
    if (forgotForm) forgotForm.style.display = 'none';
    const target = document.getElementById('ck_verify_email');
    if (target) target.value = email || '';
    if (verifyFrm) verifyFrm.style.display = 'block';
    hideLoginFields();
  };

  (function consumePendingOTP() {
    var queued = window.CK_PendingOTPEmail || '';
    if (!queued) {
      try { queued = localStorage.getItem('ck_pending_otp_email') || ''; } catch (e) {}
    }
    if (queued) {
      window.CK_ShowOTPForEmail(queued);
      try { localStorage.removeItem('ck_pending_otp_email'); } catch (e) {}
    }
  })();

    const togglePassword = document.querySelector('.ck-toggle-pass');
            const passwordField = document.getElementById('clinic_login_password');
            const eye = togglePassword.querySelector('.ck-eye');
            const eyeOff = togglePassword.querySelector('.ck-eye-off');

            togglePassword.addEventListener('click', function() {
                const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordField.setAttribute('type', type);
                eye.style.display = type === 'password' ? 'block' : 'none';
                eyeOff.style.display = type === 'password' ? 'none' : 'block';
                this.setAttribute('aria-pressed', type === 'password' ? 'false' : 'true');
            });

    // Set initial role based on admin setting
    var adminSetting = '<?php echo esc_js(get_option('clinic_registration_login_option', 'both')); ?>';
    
    if (adminSetting === 'patient') {
        loginRoleInput.value = 'patient';
        if (patientButton) {
            patientButton.classList.add('selected');
        }
    } else if (adminSetting === 'clinic') {
        loginRoleInput.value = 'clinic';
        if (clinicButton) {
            clinicButton.classList.add('selected');
        }
    }

    // Ensure the role is set when clicking a button
    function selectLoginRole(role) {
        document.querySelectorAll('.role-btn').forEach(function(btn) {
            btn.classList.remove('selected');
        });
        var button = document.getElementById('btn-login-' + role);
        if (button) {
            button.classList.add('selected');
        }
        loginRoleInput.value = role;
    }

    // Attach event listeners to the buttons if they exist
    if (patientButton) {
        patientButton.addEventListener('click', function() {
            selectLoginRole('patient');
        });
    }

    if (clinicButton) {
        clinicButton.addEventListener('click', function() {
            selectLoginRole('clinic');
        });
    }

  if (forgotLnk && forgotForm && loginForm) {
    forgotLnk.addEventListener('click', function (e) {
      e.preventDefault();
      loginForm.querySelector('input[type="submit"]').closest('p').style.display = 'none';
      forgotForm.style.display = 'block';
    });
  }
  if (cancelBtn && forgotForm) {
    cancelBtn.addEventListener('click', function () {
        forgotForm.style.display = 'none';
      loginForm.querySelector('input[type="submit"]').closest('p').style.display = 'flex';
    });
  }

    // Ensure the form is submitted with the correct role
    form.addEventListener('submit', function(event) {
        if (!loginRoleInput.value) {
            event.preventDefault();
            alert('<?php _e('Please select a role.', 'clinics-patients-login-registration'); ?>');
        }
    });

    // Adjust button widths based on admin setting
    function adjustButtonWidth() {
        if (adminSetting === 'patient' && patientButton) {
            patientButton.style.width = '100%';
            if (clinicButton) clinicButton.style.display = 'none';
        } else if (adminSetting === 'clinic' && clinicButton) {
            clinicButton.style.width = '100%';
            if (patientButton) patientButton.style.display = 'none';
        } else {
            if (patientButton) {
                patientButton.style.width = '50%';
                patientButton.style.display = 'block';
            }
            if (clinicButton) {
                clinicButton.style.width = '50%';
                clinicButton.style.display = 'block';
            }
        }
    }

    // Ensure the adjustment happens after the page has fully loaded
    window.addEventListener('load', function() {
        adjustButtonWidth();
    });
});


    </script>

    <style>
    .role-btn.selected {
        background-color: #0073aa;
        color: white;
    }
   .signin-error-message {
                margin: 20px;
                background-color: #ffebee;
                color: #c62828;
                padding: 10px;
                border: 1px solid #ef9a9a;
                border-radius: 4px;
                margin-bottom: 15px;
                text-align: center;
                font-size: 14px;
            }
            .password-container{
                position: relative;
            }
            .ck-toggle-pass {
            position: relative;
            padding: 0;
            margin: 0;
            width: 24px;
            height: 24px;
        }
        .ck-eye, .ck-eye-off {
            width: 24px;
            height: 24px;
            color: #333;
        }
        .ck-toggle-pass.ck-eye-rtl{
            left: 12px !important;
            right: auto !important;
        }
        .login-actions{
            display: flex;
    align-items: center;
    justify-content: space-between;
        }
        .forgot-passsword{
        display:flex;
        gap: 5px;
        }
        .forgot-passsword .question-mark{
            font-size: 15px;
        }
    </style>

    <?php
    return ob_get_clean();
}
add_shortcode( 'patient_login_form', 'patient_registration_login_user_login_form_shortcode' );

// Shortcode: [ck_reset_password]
function ck_reset_password_shortcode() {
    ob_start();

    $login = isset($_GET['login']) ? sanitize_text_field($_GET['login']) : '';
    $key   = isset($_GET['key'])   ? sanitize_text_field($_GET['key'])   : '';

    // If POST, attempt reset
    if ( isset($_POST['ck_reset_submit']) ) {
        if ( ! isset($_POST['ck_reset_nonce']) || ! wp_verify_nonce($_POST['ck_reset_nonce'], 'ck_reset_nonce_action') ) {
            echo '<p class="signin-error-message">'.esc_html__('Security check failed. Please try again.', 'clinics-patients-login-registration').'</p>';
        } else {
            $login = sanitize_text_field($_POST['ck_login']);
            $key   = sanitize_text_field($_POST['ck_key']);
            $pass1 = isset($_POST['ck_pass1']) ? (string)$_POST['ck_pass1'] : '';
            $pass2 = isset($_POST['ck_pass2']) ? (string)$_POST['ck_pass2'] : '';

            if ( $pass1 === '' || $pass2 === '' ) {
                echo '<p class="signin-error-message">'.esc_html__('Please enter and confirm your new password.', 'clinics-patients-login-registration').'</p>';
            } elseif ( $pass1 !== $pass2 ) {
                echo '<p class="signin-error-message">'.esc_html__('Passwords do not match.', 'clinics-patients-login-registration').'</p>';
            } elseif ( strlen($pass1) < 8 ) {
                echo '<p class="signin-error-message">'.esc_html__('Password must be at least 8 characters.', 'clinics-patients-login-registration').'</p>';
            } else {
                $user = check_password_reset_key($key, $login);
                if ( is_wp_error($user) ) {
                    echo '<p class="signin-error-message">'.esc_html__('This reset link is invalid or has expired.', 'clinics-patients-login-registration').'</p>';
                } else {
                    reset_password($user, $pass1);
                    echo '<p class="signin-success-message">'.esc_html__('Your password has been reset. You can now sign in.', 'clinics-patients-login-registration').'</p>';
                    // Optionally redirect to login page:
                    // wp_safe_redirect( site_url('/login/') ); exit;
                }
            }
        }
    }

    // If we have key+login via GET, validate before showing form
    if ( $login && $key && empty($_POST['ck_reset_submit']) ) {
        $user = check_password_reset_key($key, $login);
        if ( is_wp_error($user) ) {
            echo '<p class="signin-error-message">'.esc_html__('This reset link is invalid or has expired.', 'clinics-patients-login-registration').'</p>';
            return ob_get_clean();
        }
    }

    // Show form if key+login present (either GET or POST round-trip)
    if ( $login && $key ) :
        ?>
        <form method="post" class="ck-reset-form" style="max-width:420px;">
            <input type="hidden" name="ck_reset_nonce" value="<?php echo wp_create_nonce('ck_reset_nonce_action'); ?>">
            <input type="hidden" name="ck_login" value="<?php echo esc_attr($login); ?>">
            <input type="hidden" name="ck_key"   value="<?php echo esc_attr($key); ?>">

            <p><input type="password" name="ck_pass1" placeholder="<?php _e('New password', 'clinics-patients-login-registration'); ?>" required></p>
            <p><input type="password" name="ck_pass2" placeholder="<?php _e('Confirm new password', 'clinics-patients-login-registration'); ?>" required></p>
            <p><button type="submit" name="ck_reset_submit" class="submit_button"><?php _e('Set new password', 'clinics-patients-login-registration'); ?></button></p>
        </form>
        <?php
    endif;

    return ob_get_clean();
}
add_shortcode('ck_reset_password', 'ck_reset_password_shortcode');



/********** Admin Menu for Clinic Owners **********/

// Add admin menu item for Clinic Owners
function clinic_owners_admin_menu() {
    add_menu_page(
        'Clinic Owners',
        'Clinic Owners',
        'manage_options',
        'clinic-owners',
        'display_clinic_owners_page',
        'dashicons-admin-users',
        6
    );
}
add_action( 'admin_menu', 'clinic_owners_admin_menu' );

// Display Clinic Owners page
function display_clinic_owners_page() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'clinic_owners';
    $clinic_owners_data = $wpdb->get_results("SELECT * FROM $table_name", OBJECT_K);
    $clinic_owners = get_users(array('role' => 'clinic_owner'));

    

    echo '<div class="wrap">';
    echo '<h1 class="wp-heading-inline">Clinic Owners</h1>';

    echo '<table class="wp-list-table widefat fixed striped users">';
    echo '<thead><tr>';
    echo '<th scope="col" id="user_id" class="manage-column column-user_id">User ID</th>';
    echo '<th scope="col" id="username" class="manage-column column-username">Username</th>';
    echo '<th scope="col" id="clinic_id" class="manage-column column-clinic_id">Clinic ID</th>';
    echo '<th scope="col" id="chosen_language" class="manage-column column-chosen_language">Chosen Language</th>';
    echo '<th scope="col" id="clinic_name" class="manage-column column-clinic_name">Clinic Name</th>';
    echo '<th scope="col" id="clinic_url" class="manage-column column-clinic_url">Clinic URL</th>';
    echo '<th scope="col" id="registration_number" class="manage-column column-registration_number">Company Registration Number</th>';
    echo '<th scope="col" id="address" class="manage-column column-address">Address</th>';
    echo '<th scope="col" id="specialties" class="manage-column column-specialties">Specialties Offered</th>';
    echo '<th scope="col" id="email" class="manage-column column-email">Email</th>';
    echo '<th scope="col" id="phone" class="manage-column column-phone">Phone</th>';
    echo '<th scope="col" id="first_name" class="manage-column column-first_name">First Name</th>';
    echo '<th scope="col" id="last_name" class="manage-column column-last_name">Last Name</th>';
    echo '<th scope="col" id="account_status" class="manage-column column-account_status">Account Status</th>';
    echo '<th scope="col" id="action" class="manage-column column-action">Action</th>';
    echo '</tr></thead><tbody>';

    foreach ($clinic_owners as $owner) {
        $user_info = get_userdata($owner->ID);

        // Find the clinic owner data by user_id
        $owner_data = (object)array(
            'clinic_id' => '',
            'chosen_language' => '',
            'clinic_name' => '',
            'company_registration_number' => '',
            'address' => '',
            'specialties_offered' => ''
        );

        foreach ($clinic_owners_data as $data) {
            if ($data->user_id == $owner->ID) {
                $owner_data = $data;
                break;
            }
        }



        $author_id = $owner->ID; // Replace with the actual author ID you're interested in

        $args = array(
            'author'        => $author_id,
            'post_type'     => 'clinic', // Replace 'post' with your custom post type if needed
            'post_status'   => 'publish',
            'posts_per_page'=> 1, // Adjust if you want more than one post
        );

        $author_posts = new WP_query($args);

        if ($author_posts->have_posts()) {
            $author_posts->the_post();
            
            $post_slug = get_post_field('post_name');
            print_r($post_slug);
            wp_reset_postdata();
        } 

        // Calculate the clinic name and URL based on the clinic_id
        $clinic_url = '';
        if ($post_slug) {
            $clinic_url = get_site_url() . '/clinic/' . $post_slug; // Replace with actual URL generation logic
        }

        $status = get_user_meta($owner->ID, 'account_status', true);
        echo '<tr>';
        echo '<td>' . esc_html($owner->ID) . '</td>';
        echo '<td>' . esc_html($user_info->user_login) . '</td>';
        echo '<td>' . esc_html($owner_data->clinic_id) . '</td>';
        echo '<td>' . esc_html($owner_data->chosen_language) . '</td>';
        echo '<td>' . esc_html($owner_data->clinic_name) . '</td>';
        echo '<td><a href="' . esc_url($clinic_url) . '">' . esc_html($clinic_url) . '</a></td>';
        echo '<td>' . esc_html($owner_data->company_registration_number) . '</td>';
        echo '<td>' . esc_html($owner_data->address) . '</td>';
        echo '<td>' . esc_html($owner_data->specialties_offered) . '</td>';
        echo '<td>' . esc_html($user_info->user_email) . '</td>';
        echo '<td>' . esc_html(get_user_meta($owner->ID, 'phone_number', true)) . '</td>';
        echo '<td>' . esc_html($user_info->first_name) . '</td>';
        echo '<td>' . esc_html($user_info->last_name) . '</td>';
        echo '<td>' . ($status === 'pending' ? '<span style="color: red;">Pending</span>' : '<span style="color: green;">Approved</span>') . '</td>';
        echo '<td>' . ($status === 'pending' ? '<a href="' . wp_nonce_url("admin.php?action=approve_clinic_owner&user_id={$owner->ID}", 'approve_clinic_owner') . '">Approve</a>' : 'No action needed') . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table></div>';
}

// Handle the account approval for clinic owners
function handle_clinic_owner_approval() {
    if (isset($_GET['action']) && $_GET['action'] == 'approve_clinic_owner' && isset($_GET['user_id']) && current_user_can('edit_users')) {
        $user_id = intval($_GET['user_id']);
        check_admin_referer('approve_clinic_owner');

        update_user_meta($user_id, 'account_status', 'approved');

        // Send approval email
        $user_info = get_userdata($user_id);
        send_account_approval_email($user_info->user_email);

        wp_redirect(add_query_arg('account_approved', 'true', wp_get_referer()));
        exit;
    }
}
add_action('admin_init', 'handle_clinic_owner_approval');

/********** Custom User Columns **********/

// Add custom columns to Users table
function add_custom_user_columns($columns) {
    $columns['account_status'] = 'Account Status';
    $columns['account_action'] = 'Action';
    return $columns;
}
add_filter('manage_users_columns', 'add_custom_user_columns');

// Populate custom columns with user data
function show_custom_user_column_content($value, $column_name, $user_id) {
    if ($column_name == 'account_status') {
        $status = get_user_meta($user_id, 'account_status', true);
        if ($status === 'pending') {
            return '<span style="color: red;">Pending</span>';
        } else {
            return '<span style="color: green;">Published</span>';
        }
    } elseif ($column_name == 'account_action') {
        $status = get_user_meta($user_id, 'account_status', true);
        if ($status === 'pending') {
            return '<a href="' . wp_nonce_url("admin.php?action=approve_account&user_id={$user_id}", 'approve_account') . '">Approve Account</a>';
        } else {
            return 'No action needed';
        }
    }
    return $value;
}
add_action('manage_users_custom_column', 'show_custom_user_column_content', 10, 3);

// Make custom columns sortable
function make_custom_user_columns_sortable($columns) {
    $columns['account_status'] = 'account_status';
    return $columns;
}
add_filter('manage_users_sortable_columns', 'make_custom_user_columns_sortable');

// Handle the account approval for users
function handle_account_approval() {
    if (isset($_GET['action']) && $_GET['action'] == 'approve_account' && isset($_GET['user_id']) && current_user_can('edit_users')) {
        $user_id = intval($_GET['user_id']);
        check_admin_referer('approve_account');

        update_user_meta($user_id, 'account_status', 'published');

        // Send approval email
        $user_info = get_userdata($user_id);
        send_account_approval_email($user_info->user_email);

        wp_redirect(add_query_arg('account_approved', 'true', wp_get_referer()));
        exit;
    }
}
add_action('admin_init', 'handle_account_approval');

/********** Email Notifications **********/

// Function to send account approval email
// function send_account_approval_email($email) {
//     $subject = __('Clinic Key Account Approved', 'clinics-patients-login-registration');
//     $message = __('Congratulations! Your Clinic Key account has been approved. You can now log in to your account.', 'clinics-patients-login-registration');
//     wp_mail($email, $subject, $message);
// }


function send_account_approval_email($email) {
    $preferred_language =  pll_current_language();

    if ($preferred_language === 'ar') {
        $subject = get_option('clinic_approval_email_subject_ar', __('تمت الموافقة على الحساب الرئيسي للعيادة', 'clinics-patients-login-registration'));
        $message = get_option('clinic_approval_email_body_ar', __('تهانينا! تمت الموافقة على حساب Clinic Key الخاص بك. يمكنك الآن تسجيل الدخول إلى حسابك.', 'clinics-patients-login-registration'));
    } else {
        $subject = get_option('clinic_approval_email_subject', __('Clinic Key Account Approved', 'clinics-patients-login-registration'));
        $message = get_option('clinic_approval_email_body', __('Congratulations! Your Clinic Key account has been approved. You can now log in to your account.', 'clinics-patients-login-registration'));
    }

    wp_mail($email, $subject, $message);
}




// Add a notice after approving the account
function account_approval_notice() {
    if (isset($_GET['account_approved']) && $_GET['account_approved'] == 'true') {
        echo '<div class="updated"><p>' . esc_html( __('Account has been approved and an email notification has been sent to the user.', 'clinics-patients-login-registration') ) . '</p></div>';
    }
}

add_action('admin_notices', 'account_approval_notice');

// Send email to admin when clinic owner registers
function send_admin_notification($email, $data) {
    $admin_email = get_option('admin_email');
    $subject = __('New Clinic Owner Registration', 'clinics-patients-login-registration');
    $message = __("A new clinic owner has registered with the following details:\n\n", 'clinics-patients-login-registration');
    $message .= __("First Name: ", 'clinics-patients-login-registration') . $data['first_name'] . "\n";
    $message .= __("Last Name: ", 'clinics-patients-login-registration') . $data['last_name'] . "\n";
    $message .= __("Email: ", 'clinics-patients-login-registration') . $data['email'] . "\n";
    $message .= __("Phone Number: ", 'clinics-patients-login-registration') . $data['phone_number'] . "\n";
    $message .= __("Name of the Clinic: ", 'clinics-patients-login-registration') . $data['clinic_name'] . "\n";
    $message .= __("Company Registration Number: ", 'clinics-patients-login-registration') . $data['company_registration_number'] . "\n";
    $message .= __("Address: ", 'clinics-patients-login-registration') . $data['address'] . "\n";
    $message .= __("Specialties Offered: ", 'clinics-patients-login-registration') . implode(', ', $data['specialties_offered']) . "\n";
    $message .= __("\nPlease review and approve the account from the WordPress admin dashboard.", 'clinics-patients-login-registration');

    wp_mail($admin_email, $subject, $message);
}


// Send email to clinic owner when they register
// function send_registration_notification($email) {
//     $subject = __('Clinic Key Account Under Review', 'clinics-patients-login-registration');
//     $message = __('Thank you for registering with Clinic Key. Your account is currently under review. We will notify you via email once your account is approved.', 'clinics-patients-login-registration');
//     wp_mail($email, $subject, $message);
// }

function send_registration_notification($email) {
    $preferred_language =  pll_current_language();
    if ($preferred_language === 'ar') {
        $subject = get_option('registration_email_subject_ar', __('تسجيل عيادتك قيد المراجعة', 'clinics-patients-login-registration'));
        $message = get_option('registration_email_body_ar', __('شكرا لك على تسجيل عيادتك. حسابك قيد المراجعة حاليًا وسنقوم بإعلامك بمجرد الموافقة عليه.', 'clinics-patients-login-registration'));
    } else {
        $subject = get_option('registration_email_subject', __('Your Clinic Registration Is Under Review', 'clinics-patients-login-registration'));
        $message = get_option('registration_email_body', __('Thank you for registering your clinic. Your account is currently under review and we will notify you once it’s approved.', 'clinics-patients-login-registration'));
    }
    wp_mail($email, $subject, $message);
}






/********** Clinic Registration Settings **********/

// Hook to add admin menu under Settings
function clinic_registration_settings_menu() {
    add_options_page(
        __('Clinic Registration Settings', 'clinics-patients-login-registration'), // Page Title
        __('Clinic login/Registration Settings', 'clinics-patients-login-registration'), // Menu Title
        'manage_options', // Capability
        'clinic-registration-settings', // Menu Slug
        'clinic_registration_settings_page' // Function to display the settings page
    );
}
add_action('admin_menu', 'clinic_registration_settings_menu');




function clinic_registration_settings_page() {
    // Check if user has proper permission
    if (!current_user_can('manage_options')) {
        return;
    }

    // Check if the form has been submitted and handle the data
    if (isset($_POST['submit_clinic_settings'])) {
        // Save the radio options
        update_option('clinic_registration_login_option', sanitize_text_field($_POST['clinic_registration_login_option']));

        echo '<div class="updated"><p>' . esc_html__('Settings saved.', 'clinics-patients-login-registration') . '</p></div>';
    }

    // Retrieve saved option value
    $clinic_registration_login_option = get_option('clinic_registration_login_option', 'both'); // Default to 'both'

    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Clinic Registration Settings', 'clinics-patients-login-registration'); ?></h1>
        <form method="POST" action="">
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="clinic_registration_login_option"><?php esc_html_e('Enable the login and registration options', 'clinics-patients-login-registration'); ?></label>
                    </th>
                    <td>
                        <fieldset>
                            <label>
                                <input type="radio" name="clinic_registration_login_option" value="patient" <?php checked($clinic_registration_login_option, 'patient'); ?>>
                                <?php esc_html_e('Patient login/registration', 'clinics-patients-login-registration'); ?>
                            </label>
                            <br>
                            <label>
                                <input type="radio" name="clinic_registration_login_option" value="clinic" <?php checked($clinic_registration_login_option, 'clinic'); ?>>
                                <?php esc_html_e('Clinic login/registration', 'clinics-patients-login-registration'); ?>
                            </label>
                            <br>
                            <label>
                                <input type="radio" name="clinic_registration_login_option" value="both" <?php checked($clinic_registration_login_option, 'both'); ?>>
                                <?php esc_html_e('Enable Both', 'clinics-patients-login-registration'); ?>
                            </label>
                        </fieldset>
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Save Settings', 'clinics-patients-login-registration'), 'primary', 'submit_clinic_settings'); ?>
        </form>
    </div>
    <?php
}




/********** Custom Roles **********/

// Add custom roles for patients and clinic owners
function add_custom_roles() {
    add_role(
        'patient',
        'Patient',
        array(
            'read' => true,
        )
    );

    add_role(
        'clinic_owner',
        'Clinic Owner',
        array(
            'read' => true,
        )
    );
}
add_action('init', 'add_custom_roles');




// Hook to add the admin email settings
function clinic_admin_settings_menu() {
    add_menu_page(
        __('Clinic Admin Settings', 'clinics-patients-login-registration'), 
        __('Clinic Admin Settings', 'clinics-patients-login-registration'), 
        'manage_options', 
        'clinic-admin-settings', 
        'clinic_admin_settings_page',
        'dashicons-admin-generic', 
        6
    );
}
add_action('admin_menu', 'clinic_admin_settings_menu');

// Function to display the settings page
function clinic_admin_settings_page() {
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Clinic Admin Settings', 'clinics-patients-login-registration'); ?></h1>
        <h2 class="nav-tab-wrapper">
            <a href="?page=clinic-admin-settings&tab=clinic_approval_email" class="nav-tab <?php echo get_current_tab('clinic_approval_email'); ?>"><?php _e('Clinic Approval Email', 'clinics-patients-login-registration'); ?></a>
            <a href="?page=clinic-admin-settings&tab=registration_email" class="nav-tab <?php echo get_current_tab('registration_email'); ?>"><?php _e('Registration Email', 'clinics-patients-login-registration'); ?></a>
        </h2>
        <div class="tab-content">
            <?php
            $tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'clinic_approval_email';
            if ($tab === 'clinic_approval_email') {
                display_clinic_approval_email_settings();
            } elseif ($tab === 'registration_email') {
                display_registration_email_settings();
            }
            ?>
        </div>
    </div>
    <?php
}

// Helper function to get the current tab
function get_current_tab($tab_name) {
    $current_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'clinic_approval_email';
    return $current_tab === $tab_name ? 'nav-tab-active' : '';
}

// Display Clinic Approval Email Settings
function display_clinic_approval_email_settings() {
    if (isset($_POST['save_clinic_approval_email_settings'])) {
        // Handle form submission
        update_option('clinic_approval_email_subject', sanitize_text_field($_POST['clinic_approval_email_subject']));
        update_option('clinic_approval_email_body', wp_kses_post($_POST['clinic_approval_email_body']));
        update_option('clinic_approval_email_subject_ar', sanitize_text_field($_POST['clinic_approval_email_subject_ar']));
        update_option('clinic_approval_email_body_ar', wp_kses_post($_POST['clinic_approval_email_body_ar']));
        echo '<div class="updated"><p>' . __('Settings saved.', 'clinics-patients-login-registration') . '</p></div>';
    }

    // Get the saved options
    $email_subject = get_option('clinic_approval_email_subject', __('Your Clinic Account Has Been Approved', 'clinics-patients-login-registration'));
    $email_body = get_option('clinic_approval_email_body', __('Congratulations! Your clinic account has been approved. You can now log in to your dashboard.', 'clinics-patients-login-registration'));
    $email_subject_ar = get_option('clinic_approval_email_subject_ar', __('Your Clinic Account Has Been Approved', 'clinics-patients-login-registration'));
    $email_body_ar = get_option('clinic_approval_email_body_ar', __('Congratulations! Your clinic account has been approved. You can now log in to your dashboard.', 'clinics-patients-login-registration'));

    ?>
    <form method="post" action="">
        <h2><?php esc_html_e('Clinic Approval Email Settings', 'clinics-patients-login-registration'); ?></h2>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="clinic_approval_email_subject"><?php esc_html_e('Email Subject', 'clinics-patients-login-registration'); ?></label>
                </th>
                <td>
                    <input type="text" name="clinic_approval_email_subject" id="clinic_approval_email_subject" value="<?php echo esc_attr($email_subject); ?>" class="regular-text">
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="clinic_approval_email_subject_ar"><?php esc_html_e('Email Subject (Arabic)', 'clinics-patients-login-registration'); ?></label>
                </th>
                <td>
                    <input type="text" name="clinic_approval_email_subject_ar" id="clinic_approval_email_subject_ar" value="<?php echo esc_attr($email_subject_ar); ?>" class="regular-text">
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="clinic_approval_email_body"><?php esc_html_e('Email Body', 'clinics-patients-login-registration'); ?></label>
                </th>
                <td>
                    <textarea name="clinic_approval_email_body" id="clinic_approval_email_body" rows="10" class="large-text"><?php echo esc_textarea($email_body); ?></textarea>
                </td>
            </tr>
            
            <tr>
                <th scope="row">
                    <label for="clinic_approval_email_body_ar"><?php esc_html_e('Email Body (Arabic)', 'clinics-patients-login-registration'); ?></label>
                </th>
                <td>
                    <textarea name="clinic_approval_email_body_ar" id="clinic_approval_email_body_ar" rows="10" class="large-text"><?php echo esc_textarea($email_body_ar); ?></textarea>
                </td>
            </tr>
        </table>
        <?php submit_button(__('Save Settings', 'clinics-patients-login-registration'), 'primary', 'save_clinic_approval_email_settings'); ?>
    </form>
    <?php
}
// Display Registration Email Settings
function display_registration_email_settings() {
    if (isset($_POST['save_registration_email_settings'])) {
        // Handle form submission
        update_option('registration_email_subject', sanitize_text_field($_POST['registration_email_subject']));
        update_option('registration_email_body', wp_kses_post($_POST['registration_email_body']));
        update_option('registration_email_subject_ar', sanitize_text_field($_POST['registration_email_subject_ar']));
        update_option('registration_email_body_ar', wp_kses_post($_POST['registration_email_body_ar']));

        echo '<div class="updated"><p>' . __('Settings saved.', 'clinics-patients-login-registration') . '</p></div>';
    }

    // Get the saved options
    $email_subject = get_option('registration_email_subject', __('Your Clinic Registration Is Under Review', 'clinics-patients-login-registration'));
    $email_body = get_option('registration_email_body', __('Thank you for registering your clinic. Your account is currently under review and we will notify you once it’s approved.', 'clinics-patients-login-registration'));
    $email_subject_ar = get_option('registration_email_subject_ar', __('Your Clinic Registration Is Under Review', 'clinics-patients-login-registration'));
    $email_body_ar = get_option('registration_email_body_ar', __('Thank you for registering your clinic. Your account is currently under review and we will notify you once it’s approved.', 'clinics-patients-login-registration'));

    ?>
    <form method="post" action="">
        <h2><?php esc_html_e('Registration Email Settings', 'clinics-patients-login-registration'); ?></h2>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="registration_email_subject"><?php esc_html_e('Email Subject', 'clinics-patients-login-registration'); ?></label>
                </th>
                <td>
                    <input type="text" name="registration_email_subject" id="registration_email_subject" value="<?php echo esc_attr($email_subject); ?>" class="regular-text">
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="registration_email_subject_ar"><?php esc_html_e('Email Subject (Arabic)', 'clinics-patients-login-registration'); ?></label>
                </th>
                <td>
                    <input type="text" name="registration_email_subject_ar" id="registration_email_subject_ar" value="<?php echo esc_attr($email_subject_ar); ?>" class="regular-text">
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="registration_email_body"><?php esc_html_e('Email Body', 'clinics-patients-login-registration'); ?></label>
                </th>
                <td>
                    <textarea name="registration_email_body" id="registration_email_body" rows="10" class="large-text"><?php echo esc_textarea($email_body); ?></textarea>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="registration_email_body_ar"><?php esc_html_e('Email Body (Arabic)', 'clinics-patients-login-registration'); ?></label>
                </th>
                <td>
                    <textarea name="registration_email_body_ar" id="registration_email_body_ar" rows="10" class="large-text"><?php echo esc_textarea($email_body_ar); ?></textarea>
                </td>
            </tr>
        </table>
        <?php submit_button(__('Save Settings', 'clinics-patients-login-registration'), 'primary', 'save_registration_email_settings'); ?>
    </form>
    <?php
}
