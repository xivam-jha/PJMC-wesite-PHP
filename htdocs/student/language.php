<?php

/* ==========================================
   STUDENT WEBSITE LANGUAGE SYSTEM
========================================== */

if(session_status() === PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
session_start();
}


/* ==========================================
   LANGUAGE SELECTOR
========================================== */

?>

<div id="studentLanguageBox">

    <button
        type="button"
        id="studentLanguageButton">

        🌐 भाषा
        <span>▼</span>

    </button>


    <div id="studentLanguageMenu">

        <button type="button" data-lang="hi">
            🇮🇳 हिन्दी
        </button>

        <button type="button" data-lang="en">
            🇬🇧 English
        </button>

        <button type="button" data-lang="mai">
            🪷 मैथिली
        </button>

    </div>

</div>


<div
    id="google_translate_element"
    style="display:none;">
</div>


<style>

/* ==========================================
   LANGUAGE BUTTON
========================================== */

#studentLanguageBox{

    position:fixed;

    top:12px;

    right:12px;

    z-index:999999;

}


#studentLanguageButton{

    border:none;

    background:#fff;

    color:#0d6efd;

    padding:9px 14px;

    border-radius:25px;

    font-size:14px;

    font-weight:bold;

    box-shadow:0 5px 18px rgba(0,0,0,.20);

    cursor:pointer;

}


#studentLanguageButton span{

    font-size:10px;

    margin-left:5px;

}


#studentLanguageMenu{

    display:none;

    position:absolute;

    right:0;

    top:48px;

    width:150px;

    background:#fff;

    border-radius:14px;

    padding:7px;

    box-shadow:0 8px 25px rgba(0,0,0,.25);

}


#studentLanguageMenu button{

    width:100%;

    border:none;

    background:#fff;

    padding:10px;

    border-radius:9px;

    text-align:left;

    font-size:14px;

    cursor:pointer;

}


#studentLanguageMenu button:hover{

    background:#eef5ff;

    color:#0d6efd;

}


.goog-te-banner-frame{

    display:none !important;

}


body{

    top:0 !important;

}


/* MOBILE */

@media(max-width:600px){

    #studentLanguageBox{

        top:8px;

        right:8px;

    }


    #studentLanguageButton{

        padding:7px 10px;

        font-size:13px;

    }


    #studentLanguageMenu{

        top:42px;

        width:145px;

    }

}

</style>


<script>

/* ==========================================
   GOOGLE TRANSLATE
========================================== */

function googleTranslateElementInit(){

    new google.translate.TranslateElement({

        pageLanguage:'en',

        includedLanguages:'en,hi,mai',

        autoDisplay:false

    },'google_translate_element');

}


/* ==========================================
   LANGUAGE MENU
========================================== */

document.addEventListener(
    "DOMContentLoaded",
    function(){

        const button =
            document.getElementById(
                "studentLanguageButton"
            );

        const menu =
            document.getElementById(
                "studentLanguageMenu"
            );


        if(!button || !menu){
            return;
        }


        button.addEventListener(
            "click",
            function(e){

                e.stopPropagation();

                if(menu.style.display === "block"){

                    menu.style.display="none";

                }else{

                    menu.style.display="block";

                }

            }
        );


        menu.querySelectorAll("button")
        .forEach(function(languageButton){

            languageButton.addEventListener(
                "click",
                function(){

                    const language =
                        this.getAttribute(
                            "data-lang"
                        );


                    localStorage.setItem(
                        "student_language",
                        language
                    );


                    let attempts=0;


                    const timer=setInterval(
                        function(){

                            const select =
                                document.querySelector(
                                    ".goog-te-combo"
                                );


                            if(select){

                                select.value=language;

                                select.dispatchEvent(
                                    new Event("change")
                                );


                                clearInterval(timer);

                                menu.style.display="none";

                            }


                            attempts++;


                            if(attempts>=30){

                                clearInterval(timer);

                                menu.style.display="none";

                            }

                        },
                        500
                    );

                }
            );

        });


        document.addEventListener(
            "click",
            function(e){

                if(
                    !document
                    .getElementById(
                        "studentLanguageBox"
                    )
                    .contains(e.target)
                ){

                    menu.style.display="none";

                }

            }
        );


        /* ==========================================
           RESTORE LANGUAGE
        ========================================== */

        const savedLanguage =
            localStorage.getItem(
                "student_language"
            );


        if(savedLanguage){

            let attempts=0;


            const restoreTimer=setInterval(
                function(){

                    const select =
                        document.querySelector(
                            ".goog-te-combo"
                        );


                    if(select){

                        select.value=
                            savedLanguage;


                        select.dispatchEvent(
                            new Event("change")
                        );


                        clearInterval(
                            restoreTimer
                        );

                    }


                    attempts++;


                    if(attempts>=30){

                        clearInterval(
                            restoreTimer
                        );

                    }

                },
                500
            );

        }

    }
);

</script>


<script
src="https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit">
</script>