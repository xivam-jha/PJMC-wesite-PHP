<?php
declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="hi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1B2A4A">
    <meta name="description" content="पीजेएमसी विद्यार्थी ऐप और संबंधित वेबसाइट की गोपनीयता नीति।">
    <title> गोपनीयता नीति - PJMC Student</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{
            --navy:#1B2A4A;
            --navy2:#2C4270;
            --teal:#1F6F5C;
            --teal2:#2C9178;
            --blue:#087cff;
            --cyan:#00cfff;
            --gold:#C9A227;
            --gold-light:#E4C664;
            --paper:#FAF7F0;
            --ink:#221C16;
            --muted:#6B6258;
            --line:#E3DCC9;
            --surface:#e7ebf0;
            --shadow-dark:rgba(124,142,166,.27);
            --shadow-light:rgba(255,255,255,.94);
        }

        *{box-sizing:border-box}
        html{scroll-behavior:smooth;scroll-padding-top:18px}
        body{
            margin:0;
            min-height:100vh;
            padding:28px 16px;
            color:var(--ink);
            font-family:'Noto Sans Devanagari',Arial,Helvetica,sans-serif;
            line-height:1.85;
            background:
                radial-gradient(circle at 8% 9%,rgba(0,124,255,.10),transparent 25%),
                radial-gradient(circle at 92% 86%,rgba(44,145,120,.10),transparent 28%),
                var(--surface);
            background-attachment:fixed;
        }

        .bg-orb{
            position:fixed;
            z-index:-1;
            border-radius:50%;
            pointer-events:none;
            background:var(--surface);
            box-shadow:12px 12px 28px var(--shadow-dark),-12px -12px 28px var(--shadow-light);
            animation:float 7s ease-in-out infinite;
        }
        .orb-one{width:145px;height:145px;left:3%;top:9%}
        .orb-two{width:105px;height:105px;right:5%;bottom:10%;animation-delay:1.5s}
        .orb-three{width:48px;height:48px;right:15%;top:28%;animation-delay:2.3s}
        @keyframes float{0%,100%{transform:translateY(0)}50%{transform:translateY(-13px)}}

        .page{
            position:relative;
            width:100%;
            max-width:900px;
            margin:0 auto;
            overflow:hidden;
            border:1px solid rgba(255,255,255,.88);
            border-radius:30px;
            background:rgba(255,255,255,.88);
            box-shadow:22px 22px 48px rgba(124,142,166,.28),-16px -16px 42px rgba(255,255,255,.86);
            backdrop-filter:blur(16px);
            -webkit-backdrop-filter:blur(16px);
        }

        .header{
            position:relative;
            isolation:isolate;
            overflow:hidden;
            padding:42px 28px 36px;
            color:#fff;
            text-align:center;
            background:
                radial-gradient(circle at 15% 8%,rgba(255,255,255,.14),transparent 28%),
                radial-gradient(circle at 88% 100%,rgba(0,207,255,.15),transparent 30%),
                linear-gradient(135deg,var(--navy2),var(--navy) 72%);
        }
        .header::before,.header::after{
            content:"";
            position:absolute;
            z-index:-1;
            border-radius:50%;
            border:1px solid rgba(255,255,255,.12);
            pointer-events:none;
        }
        .header::before{width:210px;height:210px;left:-75px;top:-125px;box-shadow:0 0 0 18px rgba(255,255,255,.025),0 0 0 38px rgba(255,255,255,.02)}
        .header::after{width:160px;height:160px;right:-50px;bottom:-105px;box-shadow:0 0 0 17px rgba(0,207,255,.035)}
        .header-icon{
            display:flex;
            align-items:center;
            justify-content:center;
            width:76px;
            height:76px;
            margin:0 auto 15px;
            border:1px solid rgba(255,255,255,.75);
            border-radius:25px;
            color:var(--navy);
            font-size:33px;
            background:linear-gradient(145deg,rgba(255,255,255,.98),rgba(224,236,250,.88));
            box-shadow:0 13px 28px rgba(0,0,0,.22),inset 0 1px 0 #fff;
        }
        .header h1{margin:0 0 8px;font-size:clamp(25px,4vw,34px);line-height:1.35;font-weight:800;letter-spacing:.01em}
        .header p{margin:0;color:var(--gold-light);font-size:14px;font-weight:500}
        .header-rule{width:76px;height:4px;margin:20px auto 0;border-radius:50px;background:linear-gradient(90deg,var(--teal2),var(--gold-light),#fff);box-shadow:0 0 18px rgba(228,198,100,.24)}

        .content{padding:28px clamp(17px,4vw,40px) 34px}
        .notice{
            position:relative;
            padding:17px 18px 17px 20px;
            margin:0 0 25px;
            color:#263b60;
            border:1px solid rgba(8,124,255,.15);
            border-left:4px solid var(--blue);
            border-radius:16px;
            background:linear-gradient(135deg,rgba(236,245,255,.96),rgba(255,255,255,.92));
            box-shadow:7px 7px 16px rgba(124,142,166,.13),-5px -5px 14px rgba(255,255,255,.85);
        }
        .notice strong{color:var(--navy)}
        section{margin:0 0 23px;padding:0 0 20px;border-bottom:1px solid rgba(227,220,201,.88)}
        section:last-of-type{border-bottom:0;margin-bottom:5px}
        h2{
            display:flex;
            align-items:flex-start;
            gap:11px;
            margin:0 0 10px;
            color:var(--navy);
            font-size:clamp(17px,2.5vw,20px);
            font-weight:800;
            line-height:1.55;
        }
        .section-number{
            display:inline-flex;
            flex:0 0 31px;
            width:31px;
            height:31px;
            align-items:center;
            justify-content:center;
            margin-top:1px;
            border-radius:10px;
            color:var(--blue);
            font-family:Arial,Helvetica,sans-serif;
            font-size:13px;
            font-weight:800;
            background:var(--surface);
            box-shadow:4px 4px 8px rgba(124,142,166,.22),-4px -4px 8px rgba(255,255,255,.9);
        }
        p{margin:8px 0 12px}
        ul{margin:8px 0 12px;padding-left:25px}
        li{margin:7px 0;padding-left:3px}
        li::marker{color:var(--teal2)}
        strong{color:#263653}
        a{color:var(--teal);font-weight:700;text-decoration-thickness:1px;text-underline-offset:3px;overflow-wrap:anywhere}
        a:hover{color:var(--blue)}
        a:focus-visible{outline:3px solid rgba(8,124,255,.35);outline-offset:3px;border-radius:4px}

        .contact{
            margin-top:14px;
            padding:17px 18px;
            border:1px solid rgba(201,162,39,.3);
            border-radius:17px;
            background:linear-gradient(135deg,rgba(250,247,240,.98),rgba(255,255,255,.94));
            box-shadow:8px 8px 18px rgba(124,142,166,.12),-5px -5px 14px rgba(255,255,255,.8);
        }
        .contact-title{display:block;margin-bottom:6px;color:var(--navy);font-size:15px;font-weight:800}
        .contact-line{margin:4px 0}
        .contact-badge{display:inline-flex;align-items:center;gap:7px;margin-top:8px;padding:8px 13px;border-radius:999px;color:#fff;background:linear-gradient(110deg,var(--teal),var(--teal2));text-decoration:none;box-shadow:0 6px 14px rgba(31,111,92,.2)}
        .contact-badge:hover{color:#fff;transform:translateY(-1px)}

        .footer{
            margin-top:25px;
            padding:19px 10px 0;
            border-top:1px solid var(--line);
            color:var(--muted);
            font-size:12.5px;
            text-align:center;
        }
        .footer-date{display:inline-block;margin-top:5px;padding:5px 12px;border-radius:999px;background:var(--surface);box-shadow:inset 2px 2px 5px rgba(124,142,166,.12),inset -2px -2px 5px rgba(255,255,255,.85);font-weight:700}
        .back-top{position:fixed;right:18px;bottom:18px;display:flex;align-items:center;justify-content:center;width:44px;height:44px;border-radius:50%;color:var(--blue);font-size:21px;text-decoration:none;background:var(--surface);box-shadow:6px 6px 14px rgba(124,142,166,.27),-6px -6px 14px rgba(255,255,255,.9);transition:transform .2s ease}
        .back-top:hover{transform:translateY(-3px)}

        @media(max-width:600px){
            body{padding:12px 9px;background-attachment:scroll}
            .page{border-radius:23px}
            .header{padding:31px 17px 27px}
            .header-icon{width:66px;height:66px;border-radius:21px;font-size:29px}
            .header p{font-size:12.5px}
            .content{padding:22px 17px 27px}
            .notice{padding:14px 14px 14px 16px}
            section{margin-bottom:19px;padding-bottom:17px}
            .contact{padding:15px}
            .orb-one{width:100px;height:100px;left:-35px;top:18%}
            .orb-two{width:75px;height:75px;right:-20px;bottom:12%}
            .back-top{right:11px;bottom:11px;width:40px;height:40px}
        }
        @media(prefers-reduced-motion:reduce){
            *,*::before,*::after{scroll-behavior:auto!important;animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}
        }
    </style>
</head>
<body id="top">
<div class="bg-orb orb-one" aria-hidden="true"></div>
<div class="bg-orb orb-two" aria-hidden="true"></div>
<div class="bg-orb orb-three" aria-hidden="true"></div>

<div class="page">
    <header class="header">
        <div class="header-icon" aria-hidden="true">🔐</div>
        <h1>गोपनीयता नीति</h1>
        <p>PJMC Student — पवन झा मैथमेटिक्स क्लासेज</p>
        <div class="header-rule" aria-hidden="true"></div>
    </header>

    <main class="content">
        <div class="notice">
            यह गोपनीयता नीति बताती है कि <strong>PJMC Student</strong> ऐप और उससे संबंधित विद्यार्थी वेबसाइट पर विद्यार्थियों की जानकारी को कैसे देखा, एकत्र, उपयोग, सुरक्षित और संग्रहीत किया जाता है।
        </div>

        <section>
            <h2><span class="section-number">01</span><span>हमारे बारे में</span></h2>
            <p><strong>PJMC Student</strong>, पवन झा मैथमेटिक्स क्लासेज के विद्यार्थियों के लिए बनाई गई शैक्षणिक और विद्यार्थी-सेवा ऐप है। इसका उपयोग विद्यार्थी लॉगिन, डैशबोर्ड, पढ़ाई से संबंधित सामग्री और अन्य विद्यार्थी सुविधाओं के लिए किया जाता है।</p>
        </section>

        <section>
            <h2><span class="section-number">02</span><span>हम कौन-सी जानकारी एकत्र करते हैं</span></h2>
            <p>सेवा का उपयोग करते समय आवश्यकता के अनुसार निम्नलिखित जानकारी संसाधित की जा सकती है:</p>
            <ul>
                <li>विद्यार्थी का नाम और प्रवेश संख्या।</li>
                <li>पंजीकृत मोबाइल नंबर और लॉगिन या पहचान सत्यापन से जुड़ी जानकारी।</li>
                <li>विद्यार्थी की प्रोफ़ाइल फ़ोटो और विद्यार्थी द्वारा अपलोड की गई फ़ाइलें या तस्वीरें, जहाँ ऐसी सुविधा का उपयोग किया जाता है।</li>
                <li>लॉगिन सत्र से संबंधित जानकारी, जैसे लॉगिन का समय, पिछली सक्रियता का समय और लॉगआउट या सत्र की जानकारी।</li>
                <li>सुरक्षा और खाते या सत्र के प्रबंधन के लिए तकनीकी जानकारी, जैसे इंटरनेट प्रोटोकॉल (IP) पता।</li>
                <li>सूचनाएँ भेजने की सुविधा चालू होने पर पुश सूचनाएँ पहुँचाने के लिए सूचना या डिवाइस टोकन।</li>
            </ul>
        </section>

        <section>
            <h2><span class="section-number">03</span><span>कैमरा और अपलोड की गई फ़ाइलें</span></h2>
            <p>ऐप में प्रोफ़ाइल फ़ोटो या किसी संबंधित विद्यार्थी सुविधा के लिए कैमरे अथवा फ़ाइल अपलोड करने की सुविधा का उपयोग किया जा सकता है। कैमरे या चुनी गई फ़ाइल तक पहुँच केवल संबंधित सुविधा पूरी करने के उद्देश्य से की जाती है।</p>
        </section>

        <section>
            <h2><span class="section-number">04</span><span>जानकारी का उपयोग क्यों किया जाता है</span></h2>
            <ul>
                <li>विद्यार्थी के खाते में लॉगिन और पहचान सत्यापित करने के लिए।</li>
                <li>विद्यार्थी डैशबोर्ड और शैक्षणिक सेवाएँ उपलब्ध कराने के लिए।</li>
                <li>खाते और सत्र को सुरक्षित रखने तथा अनधिकृत पहुँच रोकने के लिए।</li>
                <li>विद्यार्थी द्वारा उपयोग की गई फ़ाइल अपलोड और फ़ोटो संबंधी सुविधाएँ उपलब्ध कराने के लिए।</li>
                <li>आवश्यक सेवा-संबंधी सूचनाएँ भेजने के लिए।</li>
                <li>तकनीकी समस्याओं को समझने तथा सुरक्षा और सेवा की विश्वसनीयता बेहतर बनाने के लिए।</li>
            </ul>
        </section>

        <section>
            <h2><span class="section-number">05</span><span>जानकारी साझा करना</span></h2>
            <p>विद्यार्थियों की व्यक्तिगत जानकारी विज्ञापन के लिए बेचने का उद्देश्य नहीं है। सेवा चलाने के लिए आवश्यक बाहरी तकनीकी सेवाओं या सेवा-प्रदाताओं—जैसे होस्टिंग, डेटाबेस और सूचनाएँ भेजने वाली व्यवस्था—के साथ जानकारी संसाधित की जा सकती है, जब सेवा उपलब्ध कराने, सुरक्षा बनाए रखने या कानूनी आवश्यकता पूरी करने के लिए ऐसा करना ज़रूरी हो।</p>
        </section>

        <section>
            <h2><span class="section-number">06</span><span>जानकारी की सुरक्षा</span></h2>
            <p>हम विद्यार्थियों की जानकारी को अनधिकृत पहुँच, दुरुपयोग या खुलासे से बचाने के लिए उचित तकनीकी और संगठनात्मक सुरक्षा उपाय अपनाने का प्रयास करते हैं। जहाँ उपलब्ध है, वहाँ वेबसाइट और ऐप के बीच जानकारी भेजने के लिए HTTPS जैसे सुरक्षित संचार का उपयोग किया जाता है।</p>
        </section>

        <section>
            <h2><span class="section-number">07</span><span>जानकारी कितने समय तक रखी जाती है</span></h2>
            <p>खाते और सेवा को चलाने के लिए आवश्यक जानकारी उतने समय तक रखी जा सकती है, जितने समय तक उसकी आवश्यकता हो। सुरक्षा, धोखाधड़ी रोकने, कानूनी या संचालन संबंधी कारणों से कुछ रिकॉर्ड अधिक समय तक भी रखे जा सकते हैं।</p>
        </section>

        <section>
            <h2><span class="section-number">08</span><span>खाता और व्यक्तिगत जानकारी हटाना</span></h2>
            <p>विद्यार्थी अपने खाते और उससे जुड़ी व्यक्तिगत जानकारी हटाने के लिए अनुरोध कर सकता है। अनुरोध मिलने पर संबंधित जानकारी की समीक्षा करके आवश्यक हटाने की प्रक्रिया की जाएगी। हालांकि, कानूनी, सुरक्षा या वैध रिकॉर्ड-संग्रह की आवश्यकता होने पर कुछ जानकारी रखी जा सकती है।</p>
            <div class="contact">
                <span class="contact-title">खाता या जानकारी हटाने का अनुरोध</span>
                <div class="contact-line">फ़ोन: <a href="tel:+919117921793">9117921793</a></div>
                <div class="contact-line">व्हाट्सऐप: <a href="https://wa.me/919117921793" target="_blank" rel="noopener noreferrer">9117921793 पर संदेश भेजें</a></div>
            </div>
        </section>

        <section>
            <h2><span class="section-number">09</span><span>बच्चों और विद्यार्थियों की गोपनीयता</span></h2>
            <p>यह सेवा विद्यार्थियों की शैक्षणिक आवश्यकताओं के लिए है। विद्यार्थी की जानकारी या गोपनीयता से संबंधित किसी प्रश्न अथवा अनुरोध के लिए अभिभावक और विद्यार्थी ऊपर दिए गए संपर्क माध्यमों का उपयोग कर सकते हैं।</p>
        </section>

        <section>
            <h2><span class="section-number">10</span><span>नीति में बदलाव</span></h2>
            <p>सेवा, तकनीक या कानूनी आवश्यकताओं में बदलाव होने पर इस गोपनीयता नीति को अद्यतन किया जा सकता है। बदला हुआ संस्करण इसी पृष्ठ पर प्रकाशित किया जाएगा।</p>
        </section>

        <section>
            <h2><span class="section-number">11</span><span>गोपनीयता संबंधी संपर्क</span></h2>
            <p>गोपनीयता, व्यक्तिगत जानकारी, जानकारी में सुधार या उसे हटाने से जुड़े प्रश्नों के लिए नीचे दिए गए संपर्क पर बात करें।</p>
            <div class="contact">
                <span class="contact-title">PJMC Student / पवन झा मैथमेटिक्स क्लासेज</span>
                <div class="contact-line">पता: वार्ड संख्या 01, सुखपुर, सुपौल, बिहार — 852130</div>
                <div class="contact-line">गोपनीयता संपर्क: <a href="tel:+919117921793">9117921793</a></div>
                <a class="contact-badge" href="https://wa.me/919117921793" target="_blank" rel="noopener noreferrer">✉ व्हाट्सऐप पर संपर्क करें</a>
            </div>
        </section>

        <footer class="footer">
            <div>© 2026 पवन झा मैथमेटिक्स क्लासेज। सर्वाधिकार सुरक्षित।</div>
            <div class="footer-date">अंतिम अद्यतन: 4 सितंबर 2026</div>
        </footer>
    </main>
</div>
<a class="back-top" href="#top" aria-label="पृष्ठ के शीर्ष पर जाएँ" title="ऊपर जाएँ">↑</a>
</body>
</html>
