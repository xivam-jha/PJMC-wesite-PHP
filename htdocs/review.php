<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config.php";


/* =========================================================
   HELPER
   ========================================================= */

function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/* =========================================================
   VARIABLES
   ========================================================= */

$errors = [];
$success = false;


/* =========================================================
   FORM SUBMIT
   ========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim(
        $_POST['name'] ?? ''
    );

    $className = trim(
        $_POST['class_name'] ?? ''
    );

    $reviewText = trim(
        $_POST['review_text'] ?? ''
    );

    $reviewRole = trim(
        $_POST['review_role'] ?? ''
    );

    $rating = (int)(
        $_POST['rating'] ?? 5
    );


    /* =====================================================
       VALIDATION
       ===================================================== */

    if (
        $name === '' ||
        mb_strlen($name) < 2
    ) {

        $errors[] =
            "Please enter your name.";

    }


    if (
        $reviewText === '' ||
        mb_strlen($reviewText) < 10
    ) {

        $errors[] =
            "Please write at least 10 characters in your review.";

    }


    $rating = max(
        1,
        min(5, $rating)
    );

    /* =====================================================
       REVIEW ROLE
       Student / Parent
       ===================================================== */

    if (!in_array($reviewRole, ['student', 'parent'], true)) {

        $errors[] =
            "Please select whether you are a Student or Parent.";

    }

    /*
     * Keep old databases working by adding the column once.
     */
    if (!$errors) {
        try {
            $conn->exec("
                ALTER TABLE reviews
                ADD COLUMN review_role
                ENUM('student','parent')
                NOT NULL DEFAULT 'student'
                AFTER class_name
            ");
        } catch (Throwable $e) {
            /* Column may already exist. Continue normally. */
        }
    }


    /* =====================================================
       PHOTO UPLOAD
       ===================================================== */

    $photoPath = null;


    if (
        isset($_FILES['photo']) &&
        $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        if (
            $_FILES['photo']['error']
            !== UPLOAD_ERR_OK
        ) {

            $errors[] =
                "Photo upload failed.";

        } else {

            $allowedTypes = [

                'image/jpeg' => 'jpg',

                'image/png' => 'png',

                'image/webp' => 'webp'

            ];


            $finfo = new finfo(
                FILEINFO_MIME_TYPE
            );


            $mime = $finfo->file(
                $_FILES['photo']['tmp_name']
            );


            if (
                !isset(
                    $allowedTypes[$mime]
                )
            ) {

                $errors[] =
                    "Only JPG, PNG or WEBP photos are allowed.";

            }


            if (
                $_FILES['photo']['size']
                > 2 * 1024 * 1024
            ) {

                $errors[] =
                    "Photo must be 2 MB or smaller.";

            }


            /* =================================================
               SAVE PHOTO
               ================================================= */

            if (!$errors) {

                $uploadDir =
                    __DIR__
                    . "/assets/uploads/reviews/";


                if (
                    !is_dir($uploadDir)
                ) {

                    mkdir(
                        $uploadDir,
                        0755,
                        true
                    );

                }


                $filename =
                    "review_"
                    . bin2hex(
                        random_bytes(12)
                    )
                    . "."
                    . $allowedTypes[$mime];


                $target =
                    $uploadDir
                    . $filename;


                if (
                    !move_uploaded_file(
                        $_FILES['photo']['tmp_name'],
                        $target
                    )
                ) {

                    $errors[] =
                        "Could not save the uploaded photo.";

                } else {

                    $photoPath =
                        "assets/uploads/reviews/"
                        . $filename;

                }

            }

        }

    }


    /* =====================================================
       INSERT REVIEW
       ===================================================== */

    if (!$errors) {

        try {

            $stmt = $conn->prepare("
                INSERT INTO reviews
                (
                    name,
                    class_name,
                    review_role,
                    review_text,
                    rating,
                    photo,
                    status
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    'pending'
                )
            ");


            $stmt->execute([

                $name,

                $reviewRole === 'parent'
                    ? (
                        trim($_POST['parent_role'] ?? '') !== ''
                            ? trim($_POST['parent_role'])
                            : 'Parent'
                    )
                    : (
                        $className !== ''
                            ? $className
                            : null
                    ),

                $reviewRole,

                $reviewText,

                $rating,

                $photoPath

            ]);


            $success = true;


            /*
             * Form values clear after success
             */

            $_POST = [];


        } catch (Throwable $e) {

            $errors[] =
                "Review submit नहीं हो पाया। कृपया दोबारा कोशिश करें।";

        }

    }

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    Write a Review | PJMC
</title>


<link
    rel="preconnect"
    href="https://fonts.googleapis.com"
>

<link
    rel="preconnect"
    href="https://fonts.gstatic.com"
    crossorigin
>


<link
    href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"
    rel="stylesheet"
>


<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
>


<style>

/* =========================================================
   RESET
   ========================================================= */

*{
    box-sizing:border-box;
}


html{
    scroll-behavior:smooth;
}


body{

    margin:0;

    min-height:100vh;

    font-family:
        Poppins,
        Arial,
        sans-serif;

    color:#172033;

    background:

        radial-gradient(
            circle at top right,
            #dbeafe,
            transparent 34%
        ),

        linear-gradient(
            145deg,
            #f8fbff,
            #eef4ff
        );

}


/* =========================================================
   PAGE
   ========================================================= */

.review-page{

    width:min(
        680px,
        100%
    );

    margin:auto;

    padding:
        25px
        15px
        45px;

}


/* =========================================================
   MAIN BOX
   ========================================================= */

.review-box{

    overflow:hidden;

    border-radius:28px;

    background:#fff;

    border:
        1px solid
        rgba(15,23,42,.08);

    box-shadow:
        0 25px 70px
        rgba(15,23,42,.12);

}


/* =========================================================
   HEADER
   ========================================================= */

.review-header{

    padding:
        30px
        25px;

    color:#fff;

    background:

        linear-gradient(
            135deg,
            #0f2f75,
            #2563eb
        );

}


.review-header h1{

    margin:0;

    font-size:27px;

    font-weight:800;

}


.review-header h1 i{

    margin-right:7px;

}


.review-header p{

    margin:
        7px
        0
        0;

    color:#dbeafe;

    font-size:13px;

    line-height:1.6;

}


/* =========================================================
   PREMIUM ROLE SELECTOR
   ========================================================= */

.role-picker{
    margin-bottom:20px;
}

.role-options{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:11px;
}

.role-option{
    position:relative;
    display:block;
    cursor:pointer;
}

.role-option input{
    position:absolute;
    width:1px;
    height:1px;
    opacity:0;
    pointer-events:none;
}

.role-card{
    position:relative;
    overflow:hidden;
    min-height:88px;
    display:flex;
    align-items:center;
    gap:12px;
    padding:13px 14px;
    border:1px solid #dbe3ef;
    border-radius:18px;
    background:
        linear-gradient(145deg,#ffffff,#f8fbff);
    box-shadow:0 8px 22px rgba(15,23,42,.045);
    transition:.25s ease;
}

.role-card::after{
    content:"";
    position:absolute;
    width:100px;
    height:100px;
    right:-50px;
    top:-55px;
    border-radius:50%;
    background:rgba(37,99,235,.06);
    transition:.3s ease;
}

.role-card:hover{
    transform:translateY(-2px);
    border-color:#bfdbfe;
    box-shadow:0 13px 30px rgba(37,99,235,.09);
}

.role-option input:checked + .role-card{
    border-color:#2563eb;
    background:
        linear-gradient(145deg,#eff6ff,#ffffff);
    box-shadow:
        0 13px 30px rgba(37,99,235,.12),
        0 0 0 3px rgba(37,99,235,.08);
}

.role-option input:checked + .role-card::after{
    background:rgba(37,99,235,.13);
    transform:scale(1.35);
}

.role-icon{
    position:relative;
    z-index:1;
    flex:0 0 48px;
    width:48px;
    height:48px;
    display:grid;
    place-items:center;
    border-radius:15px;
    color:#2563eb;
    background:linear-gradient(145deg,#eaf2ff,#dbeafe);
    border:1px solid #dbeafe;
    font-size:19px;
    box-shadow:
        inset 0 1px 0 rgba(255,255,255,.9),
        0 7px 18px rgba(37,99,235,.10);
    transition:.25s ease;
}

.role-option input:checked + .role-card .role-icon{
    color:#fff;
    background:linear-gradient(135deg,#2563eb,#4338ca);
    transform:scale(1.04);
    box-shadow:0 10px 23px rgba(37,99,235,.22);
}

.role-copy{
    position:relative;
    z-index:1;
    min-width:0;
}

.role-copy strong{
    display:block;
    color:#172033;
    font-size:13px;
    font-weight:800;
}

.role-copy small{
    display:block;
    margin-top:3px;
    color:#64748b;
    font-size:10px;
    line-height:1.45;
}

.role-check{
    position:relative;
    z-index:1;
    margin-left:auto;
    flex:0 0 22px;
    width:22px;
    height:22px;
    display:grid;
    place-items:center;
    border:2px solid #cbd5e1;
    border-radius:50%;
    color:transparent;
    background:#fff;
    font-size:9px;
    transition:.2s ease;
}

.role-option input:checked + .role-card .role-check{
    border-color:#2563eb;
    color:#fff;
    background:#2563eb;
}

.role-helper{
    margin:6px 0 0;
    color:#64748b;
    font-size:10px;
}

@keyframes roleGlow{
    0%,100%{box-shadow:0 13px 30px rgba(37,99,235,.10),0 0 0 3px rgba(37,99,235,.06)}
    50%{box-shadow:0 15px 34px rgba(37,99,235,.15),0 0 0 4px rgba(37,99,235,.08)}
}

.role-option input:checked + .role-card{
    animation:roleGlow 2.8s ease-in-out infinite;
}

/* =========================================================
   FORM
   ========================================================= */

.review-form{

    padding:25px;

}


.field{

    margin-bottom:18px;

}


label{

    display:block;

    margin-bottom:7px;

    font-size:13px;

    font-weight:800;

}


input,
textarea{

    width:100%;

    border:
        1px solid
        #dbe3ef;

    border-radius:13px;

    padding:
        12px
        13px;

    outline:none;

    font-family:inherit;

    font-size:13px;

    color:#172033;

    background:#fff;

    transition:.2s ease;

}


input:focus,
textarea:focus{

    border-color:#2563eb;

    box-shadow:
        0 0 0 4px
        rgba(37,99,235,.08);

}


textarea{

    min-height:130px;

    resize:vertical;

    line-height:1.6;

}


/* =========================================================
   RATING
   ========================================================= */

.rating-title{

    margin-bottom:8px;

}


.rating-row{

    display:flex;

    flex-direction:row-reverse;

    justify-content:flex-end;

    gap:4px;

}


.rating-row input{

    display:none;

}


.rating-row label{

    width:auto;

    margin:0;

    color:#cbd5e1;

    font-size:31px;

    line-height:1;

    cursor:pointer;

    transition:.15s ease;

}


.rating-row label:hover,
.rating-row label:hover ~ label,
.rating-row input:checked ~ label{

    color:#f59e0b;

    transform:
        scale(1.05);

}


/* =========================================================
   PHOTO
   ========================================================= */

.photo-note{

    margin-top:6px;

    color:#64748b;

    font-size:11px;

    line-height:1.5;

}


/* =========================================================
   ALERT
   ========================================================= */

.alert{

    padding:
        13px
        15px;

    border-radius:13px;

    margin-bottom:18px;

    font-size:12px;

    line-height:1.6;

}


.alert-error{

    color:#991b1b;

    background:#fef2f2;

    border:
        1px solid
        #fecaca;

}


.alert-success{

    color:#166534;

    background:#f0fdf4;

    border:
        1px solid
        #bbf7d0;

}


/* =========================================================
   SUBMIT
   ========================================================= */

.submit-btn{

    width:100%;

    border:0;

    border-radius:14px;

    padding:14px;

    color:#fff;

    background:

        linear-gradient(
            135deg,
            #2563eb,
            #4338ca
        );

    font-family:inherit;

    font-size:14px;

    font-weight:800;

    cursor:pointer;

    box-shadow:
        0 10px 25px
        rgba(37,99,235,.20);

    transition:.25s ease;

}


.submit-btn:hover{

    transform:
        translateY(-2px);

    box-shadow:
        0 14px 30px
        rgba(37,99,235,.25);

}


.submit-btn i{

    margin-right:6px;

}


/* =========================================================
   BACK
   ========================================================= */

.back-link{

    display:block;

    margin-top:15px;

    text-align:center;

    color:#2563eb;

    text-decoration:none;

    font-size:12px;

    font-weight:700;

}


.back-link:hover{

    text-decoration:underline;

}


/* =========================================================
   MOBILE
   ========================================================= */

@media(max-width:480px){

    .review-page{

        padding:
            15px
            10px
            35px;

    }


    .review-box{

        border-radius:22px;

    }


    .review-header{

        padding:25px 20px;

    }


    .review-header h1{

        font-size:23px;

    }


    .review-form{

        padding:20px;

    }


    .rating-row label{

        font-size:28px;

    }

    .role-options{
        grid-template-columns:1fr;
    }

    .role-card{
        min-height:80px;
    }

}

</style>

</head>


<body>


<div class="review-page">

    <div class="review-box">


        <!-- =================================================
             HEADER
             ================================================= -->

        <div class="review-header">

            <h1>

                <i
                    class="fa-solid fa-star"
                ></i>

                Write a Review

            </h1>


            <p>

                अपना experience हमारे साथ share करें।
                आपका review admin approval के बाद
                website पर दिखाई देगा।

            </p>

        </div>


        <!-- =================================================
             FORM
             ================================================= -->

        <form

            method="post"

            enctype="multipart/form-data"

            class="review-form"

        >


            <?php if ($success): ?>


                <!-- =========================================
                     SUCCESS
                     ========================================= -->

                <div
                    class="alert alert-success"
                >

                    <strong>
                        Thank you! ❤️
                    </strong>

                    <br>

                    आपका review successfully
                    submit हो गया है।

                    <br>

                    Admin approval के बाद
                    यह website पर दिखाई देगा।

                </div>


                <a
                    href="index.php"
                    class="back-link"
                >

                    <i
                        class="fa-solid fa-arrow-left"
                    ></i>

                    Back to Website

                </a>


            <?php else: ?>


                <!-- =========================================
                     ERRORS
                     ========================================= -->

                <?php if ($errors): ?>

                    <div
                        class="alert alert-error"
                    >

                        <?php foreach ($errors as $error): ?>

                            <div>

                                •
                                <?php
                                echo h($error);
                                ?>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>


                <!-- =========================================
                     REVIEW TYPE
                     ========================================= -->

                <div class="field role-picker">

                    <label>
                        Who are you? *
                    </label>

                    <div class="role-options">

                        <label class="role-option">

                            <input
                                type="radio"
                                name="review_role"
                                value="student"
                                <?php echo (($_POST['review_role'] ?? '') === 'student') ? 'checked' : ''; ?>
                            >

                            <span class="role-card">

                                <span class="role-icon">
                                    <i class="fa-solid fa-user-graduate"></i>
                                </span>

                                <span class="role-copy">
                                    <strong>Student</strong>
                                    <small>मैं खुद का experience share कर रहा/रही हूँ।</small>
                                </span>

                                <span class="role-check">
                                    <i class="fa-solid fa-check"></i>
                                </span>

                            </span>

                        </label>


                        <label class="role-option">

                            <input
                                type="radio"
                                name="review_role"
                                value="parent"
                                <?php echo (($_POST['review_role'] ?? '') === 'parent') ? 'checked' : ''; ?>
                            >

                            <span class="role-card">

                                <span class="role-icon">
                                    <i class="fa-solid fa-people-roof"></i>
                                </span>

                                <span class="role-copy">
                                    <strong>Parent</strong>
                                    <small>मैं अपने बच्चे के experience पर review दे रहा/रही हूँ।</small>
                                </span>

                                <span class="role-check">
                                    <i class="fa-solid fa-check"></i>
                                </span>

                            </span>

                        </label>

                    </div>

                    <p class="role-helper">
                        Review website पर दिखाते समय Student / Parent पहचान के साथ इस्तेमाल की जाएगी।
                    </p>

                </div>


                <!-- =========================================
                     NAME
                     ========================================= -->

                <div class="field">

                    <label
                        for="name"
                    >

                        Your Name *

                    </label>


                    <input

                        type="text"

                        id="name"

                        name="name"

                        maxlength="120"

                        required

                        autocomplete="name"

                        value="<?php
                        echo h(
                            $_POST['name']
                            ?? ''
                        );
                        ?>"

                        placeholder="Enter your name"

                    >

                </div>


                <!-- =========================================
                     CLASS
                     ========================================= -->

                <div
                    class="field"
                    id="classField"
                >

                    <label
                        for="class_name"
                        id="classFieldLabel"
                    >

                        Class

                    </label>


                    <input

                        type="text"

                        id="class_name"

                        name="class_name"

                        maxlength="80"

                        value="<?php
                        echo h(
                            $_POST['class_name']
                            ?? ''
                        );
                        ?>"

                        placeholder="Example: Class 9"

                    >


                    <select
                        id="parent_role"
                        name="parent_role"
                        style="display:none;width:100%;border:1px solid #dbe3ef;border-radius:13px;padding:12px 13px;outline:none;font-family:inherit;font-size:13px;color:#172033;background:#fff;cursor:pointer;"
                    >

                        <option value="">Select Parent Role</option>

                        <?php
                        $selectedParentRole =
                            $_POST['parent_role']
                            ?? (
                                (($_POST['review_role'] ?? 'student') === 'parent')
                                    ? 'Parent'
                                    : ''
                            );

                        foreach (
                            [
                                'Father',
                                'Mother',
                                'Guardian',
                                'Parent'
                            ] as $parentRoleOption
                        ):
                        ?>

                            <option
                                value="<?php echo h($parentRoleOption); ?>"
                                <?php echo $selectedParentRole === $parentRoleOption ? 'selected' : ''; ?>
                            >
                                <?php echo h($parentRoleOption); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- =========================================
                     RATING
                     ========================================= -->

                <div class="field">

                    <label
                        class="rating-title"
                    >

                        Your Rating *

                    </label>


                    <div
                        class="rating-row"
                    >


                        <?php for (
                            $i = 5;
                            $i >= 1;
                            $i--
                        ): ?>


                            <input

                                type="radio"

                                id="rating<?php
                                echo $i;
                                ?>"

                                name="rating"

                                value="<?php
                                echo $i;
                                ?>"

                                <?php

                                echo (
                                    (int)(
                                        $_POST['rating']
                                        ?? 5
                                    )
                                    === $i
                                )
                                    ? 'checked'
                                    : '';

                                ?>

                            >


                            <label

                                for="rating<?php
                                echo $i;
                                ?>"

                                title="<?php
                                echo $i;
                                ?> stars"

                            >

                                ★

                            </label>


                        <?php endfor; ?>


                    </div>

                </div>


                <!-- =========================================
                     REVIEW
                     ========================================= -->

                <div class="field">

                    <label
                        for="review_text"
                    >

                        Your Review *

                    </label>


                    <textarea

                        id="review_text"

                        name="review_text"

                        maxlength="1000"

                        required

                        placeholder="अपना experience यहाँ लिखें..."

                    ><?php
                    echo h(
                        $_POST['review_text']
                        ?? ''
                    );
                    ?></textarea>

                </div>


                <!-- =========================================
                     PHOTO
                     ========================================= -->

                <div class="field">

                    <label
                        for="photo"
                    >

                        Your Photo

                    </label>


                    <input

                        type="file"

                        id="photo"

                        name="photo"

                        accept="
                            image/jpeg,
                            image/png,
                            image/webp
                        "

                    >


                    <div
                        class="photo-note"
                    >

                        Optional • JPG, PNG or WEBP
                        • Maximum 2 MB

                    </div>

                </div>


                <!-- =========================================
                     SUBMIT
                     ========================================= -->

                <button

                    type="submit"

                    class="submit-btn"

                >

                    <i
                        class="fa-solid fa-paper-plane"
                    ></i>

                    Submit Review

                </button>


                <!-- =========================================
                     BACK
                     ========================================= -->

                <a

                    href="index.php"

                    class="back-link"

                >

                    <i
                        class="fa-solid fa-arrow-left"
                    ></i>

                    Back to Website

                </a>


            <?php endif; ?>


        </form>

    </div>

</div>


<script>
(function(){

    const roleInputs =
        document.querySelectorAll(
            'input[name="review_role"]'
        );

    const classField =
        document.getElementById("classField");

    const classInput =
        document.getElementById("class_name");

    const parentSelect =
        document.getElementById("parent_role");

    const classLabel =
        document.getElementById("classFieldLabel");

    function updateRoleField()
    {
        let selected = "student";

        roleInputs.forEach(function(input){
            if (input.checked) {
                selected = input.value;
            }
        });

        if (selected === "parent") {

            classLabel.textContent = "Parent";

            classInput.style.display = "none";
            classInput.removeAttribute("required");

            parentSelect.style.display = "";

            /*
             * If the parent has not selected anything yet,
             * automatically select "Parent".
             */
            if (
                !parentSelect.value &&
                <?php echo json_encode(($_POST['review_role'] ?? '') === 'parent'); ?>
            ) {
                parentSelect.value = "Parent";
            }

            /*
             * Keep the selected parent role synchronized
             * with the database field.
             */
            if (parentSelect.value) {
                classInput.value = parentSelect.value;
            }

        } else {

            classLabel.textContent = "Class";

            parentSelect.style.display = "none";
            parentSelect.value = "";

            classInput.style.display = "";
            classInput.placeholder = "Example: Class 9";
        }
    }

    parentSelect.addEventListener("change", function(){
        classInput.value = this.value;
    });

    roleInputs.forEach(function(input){
        input.addEventListener(
            "change",
            updateRoleField
        );
    });

    updateRoleField();

})();
</script>

</body>

</html>