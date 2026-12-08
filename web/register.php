<?php
require 'db.php';
require 'mailer.php';
require_once __DIR__.'/includes/showcase_view.php';

$message = "";
$first = $last = $email = "";
$preference = 'artist';
$selectPreference = showcaseEnabled();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !validCsrf()) {
    $message = '<p class="alert alert-danger" role="alert">Your form expired. Please try again.</p>';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !rateAllowed('register', 5, 900)) {
    $message = '<p class="alert alert-danger" role="alert">Too many requests. Please try again in 15 minutes.</p>';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $first = trim(is_string($_POST['firstname'] ?? null) ? $_POST['firstname'] : '');
    $last = trim(is_string($_POST['lastname'] ?? null) ? $_POST['lastname'] : '');
    $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
    $pass = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $preference = $selectPreference ? showcasePreference(field('studio_preference') ?: 'artist') : 'artist';

    if (
        $preference !== null &&
        !empty($first) &&
        !empty($last) &&
        !empty($email) &&
        filter_var($email, FILTER_VALIDATE_EMAIL) !== false &&
        strlen($pass) >= 12 && strlen($pass) <= 72 && strlen($first) <= 100 && strlen($last) <= 100 && strlen($email) <= 255
    ) {

        try {

            // Check whether the email already exists
            $stmt = $pdo->prepare(
                "SELECT userID FROM users WHERE LOWER(Email) = LOWER(?)"
            );

            $stmt->execute([$email]);

            if ($stmt->fetchColumn() !== false) {

                $message = "
                    <p class='alert alert-danger mb-4' role='alert'>
                        Email already registered!
                    </p>
                ";

            } else {

                // Escape the name used in the HTML email.
                $safeFirst = htmlspecialchars($first, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");

                // Hash password before storing it
                $hashedPass = password_hash(
                    $pass,
                    PASSWORD_BCRYPT
                );

                // Generate secure verification token
                $verificationToken = bin2hex(
                    random_bytes(16)
                );

                // Create account as unverified
                $preferenceColumn = $selectPreference ? ', studio_preference' : '';
                $preferenceValue = $selectPreference ? ', ?' : '';
                $insert = $pdo->prepare(
                    "INSERT INTO users
                    (
                        FirstName,
                        LastName,
                        Email,
                        Password,
                        Status,
                        EmailVerified,
                        EmailVerificationToken,
                        EmailVerificationExpiresAt,
                        RegDatetime{$preferenceColumn}
                    )
                    VALUES (?, ?, ?, ?, 0, 0, ?, (NOW() + make_interval(mins => 30)), NOW(){$preferenceValue})"
                );

                $params = [
                    $first,
                    $last,
                    $email,
                    $hashedPass,
                    $verificationToken
                ];
                if ($selectPreference) { $params[] = $preference; }
                $insert->execute($params);

                $emailSubject = "Verify Your StudioVault Account";
                $emailContent = "<h2>Welcome, {$safeFirst}!</h2><p>Enter the following code on the StudioVault email verification page within 30 minutes:</p><p><strong>{$verificationToken}</strong></p><p>If you did not create this account, ignore this email.</p>";

                // Send verification email
                if (
                    sendSystemMail(
                        $email,
                        "{$first} {$last}",
                        $emailSubject,
                        $emailContent
                    )
                ) {

                    $message = "
                        <p class='alert alert-success mb-4' role='status'>
                            Account created successfully!
                            A verification email has been sent to
                            <strong>"
                            . htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8")
                            . "</strong>.
                        </p>
                    ";

                } else {

                    $message = "
                        <p class='alert alert-warning mb-4' role='alert'>
                            Account created successfully,
                            but the verification email could not
                            be sent.
                            Visit email verification below to request a new code.
                        </p>
                    ";
                }
            }

        } catch (\PDOException $e) {
            error_log("Registration database error: " . $e->getMessage());

            $message = "
                <p class='alert alert-danger mb-4' role='alert'>
                    Registration unavailable:
                    We could not create your account. Please try again later.
                </p>
            ";
        }

    } else {

        $message = "
            <p class='alert alert-warning mb-4' role='alert'>
                Please complete all fields, enter a valid email address, and use a password between 12 and 72 characters.
            </p>
        ";
    }
}
?>
<?php
require_once __DIR__.'/includes/view.php';
pageStart('Create an account','GET STARTED','Create your account.','Start organizing your creative work in a private StudioVault workspace.');
echo $message;
?>
<form method="post"><?php csrfInput(); ?>
  <div class="row g-3 mb-3"><div class="col-sm-6"><label for="firstname" class="form-label">First name</label><input type="text" class="form-control" id="firstname" name="firstname" autocomplete="given-name" maxlength="100" value="<?= escape($first) ?>" required></div><div class="col-sm-6"><label for="lastname" class="form-label">Last name</label><input type="text" class="form-control" id="lastname" name="lastname" autocomplete="family-name" maxlength="100" value="<?= escape($last) ?>" required></div></div>
  <div class="mb-3"><label for="email" class="form-label">Email address</label><input type="email" class="form-control" id="email" name="email" autocomplete="email" inputmode="email" autocapitalize="none" spellcheck="false" maxlength="255" aria-describedby="email-help" value="<?= escape($email) ?>" required><div id="email-help" class="form-text">We'll send your verification code here.</div></div>
  <div class="mb-4"><label for="password" class="form-label">Password</label><div class="input-group"><input type="password" class="form-control" id="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" aria-describedby="password-help" required><button type="button" class="btn btn-outline-secondary password-toggle" aria-controls="password" aria-label="Show password" aria-pressed="false" data-toggle-password hidden>Show</button></div><div id="password-help" class="form-text">Use 12–72 characters.</div></div>
  <div class="verification-note mb-4 small"><strong class="d-block mb-1">Secure account setup</strong>Verify your email, then sign in and set up your authenticator to activate your workspace.</div>
  <?php if ($selectPreference) { showcasePreferenceField($preference ?? 'artist'); } ?>
  <button type="submit" class="btn btn-primary w-100 py-3">Create account</button>
</form>
<div class="auth-secondary text-center"><p class="small mb-2">Already have an account? <a href="login.php">Sign in</a></p><p class="small mb-0"><a href="verify_email.php">Enter your email verification code</a></p></div>
<?php pageEnd(); ?>

