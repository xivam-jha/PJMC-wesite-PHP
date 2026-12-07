<?php

error_reporting(E_ALL);
ini_set('display_errors',1);

if(session_status()===PHP_SESSION_NONE){
    session_name('PJMC_STUDENT_SESSION');
    session_start();
}

if(!isset($_SESSION['student_id'])){
    header("Location:login.php");
    exit;
}

require_once("../config.php");

$student_id=(int)$_SESSION['student_id'];

$stmt=$conn->prepare("
    SELECT id, student_name, photo
    FROM students
    WHERE id=?
    LIMIT 1
");
$stmt->execute([$student_id]);
$student=$stmt->fetch(PDO::FETCH_ASSOC);

if(!$student){
    session_destroy();
    header("Location:login.php");
    exit;
}

$photo="../uploads/students/default.png";

if(!empty($student['photo'])){
    $candidate="../uploads/students/".basename((string)$student['photo']);
    if(is_file($candidate)){
        $photo=$candidate;
    }
}
?>
<!doctype html>
<html lang="hi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit Photo</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<style>
:root{
  --neo:#e8ecf1;
  --dark:#2f3746;
  --muted:#8a93a3;
  --shadow:#c3c9d1;
  --white:#fff;
  --blue:#5b7fe0;
  --red:#e0645f;
}

*{box-sizing:border-box}
body{
  margin:0;
  min-height:100vh;
  padding:16px 12px 30px;
  background:var(--neo);
  color:var(--dark);
  font-family:'Segoe UI',Roboto,Arial,sans-serif;
}

.editor-shell{
  width:100%;
  max-width:760px;
  margin:0 auto;
}

.editor-card{
  background:var(--neo);
  border-radius:26px;
  padding:18px;
  box-shadow:10px 10px 24px var(--shadow),-10px -10px 24px var(--white);
}

.editor-head{
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:12px;
  flex-wrap:wrap;
  margin-bottom:14px;
}

.editor-title{
  font-size:20px;
  font-weight:900;
}

.editor-sub{
  color:var(--muted);
  font-size:12px;
}

.crop-area{
  position:relative;
  width:100%;
  max-width:520px;
  margin:0 auto;
  aspect-ratio:1/1;
  overflow:hidden;
  border-radius:24px;
  background:#cfd5dd;
  box-shadow:inset 8px 8px 16px rgba(0,0,0,.12),
             inset -8px -8px 16px rgba(255,255,255,.55);
}

.crop-area canvas{
  width:100%;
  height:100%;
  display:block;
}

.crop-frame{
  position:absolute;
  inset:10%;
  border:2px solid rgba(255,255,255,.95);
  border-radius:50%;
  box-shadow:0 0 0 9999px rgba(15,23,42,.30);
  pointer-events:none;
}

.controls{
  display:grid;
  grid-template-columns:repeat(5,1fr);
  gap:10px;
  margin-top:16px;
}

.control-btn{
  min-height:46px;
  border:0;
  border-radius:14px;
  background:var(--neo);
  color:var(--dark);
  box-shadow:5px 5px 10px var(--shadow),-5px -5px 10px var(--white);
  font-weight:800;
}

.control-btn:active{
  transform:scale(.97);
  box-shadow:inset 4px 4px 8px var(--shadow),inset -4px -4px 8px var(--white);
}

.action-row{
  display:flex;
  gap:10px;
  margin-top:16px;
}

.action-row a,
.action-row button{
  flex:1;
  min-height:48px;
  border:0;
  border-radius:15px;
  font-weight:900;
}

.cancel-btn{
  background:var(--neo);
  color:#6b7280;
  box-shadow:5px 5px 10px var(--shadow),-5px -5px 10px var(--white);
  text-decoration:none;
  display:flex;
  align-items:center;
  justify-content:center;
}

.save-btn{
  background:var(--neo);
  color:#5d9b76;
  box-shadow:5px 5px 10px var(--shadow),-5px -5px 10px var(--white);
}

.hint{
  margin-top:12px;
  color:var(--muted);
  text-align:center;
  font-size:12px;
  line-height:1.5;
}

@media(max-width:600px){
  .editor-card{padding:14px;border-radius:22px}
  .controls{grid-template-columns:repeat(3,1fr)}
  .action-row{flex-direction:column}
  .crop-area{border-radius:20px}
}
</style>
</head>

<body>

<div class="editor-shell">
  <div class="editor-card">

    <div class="editor-head">
      <div>
        <div class="editor-title">
          <i class="fa-solid fa-crop-simple"></i>
          Photo Edit करें
        </div>
        <div class="editor-sub">
          <?php echo htmlspecialchars($student['student_name']); ?>
        </div>
      </div>

      <a href="profile.php" class="btn btn-light">
        <i class="fa-solid fa-arrow-left"></i>
        वापस
      </a>
    </div>

    <form id="editForm"
          action="save_edited_photo.php"
          method="POST">

      <input type="hidden" name="image_data" id="imageData">
      <input type="hidden" name="crop_size" value="square">

      <div class="crop-area" id="cropArea">
        <canvas id="editorCanvas"></canvas>
        <div class="crop-frame"></div>
      </div>

      <div class="controls">

        <button type="button" class="control-btn" id="zoomOut">
          <i class="fa-solid fa-minus"></i>
          Zoom
        </button>

        <button type="button" class="control-btn" id="zoomIn">
          <i class="fa-solid fa-plus"></i>
          Zoom
        </button>

        <button type="button" class="control-btn" id="rotateLeft">
          <i class="fa-solid fa-rotate-left"></i>
          Left
        </button>

        <button type="button" class="control-btn" id="rotateRight">
          <i class="fa-solid fa-rotate-right"></i>
          Right
        </button>

        <button type="button" class="control-btn" id="resetEdit">
          <i class="fa-solid fa-arrow-rotate-left"></i>
          Reset
        </button>

      </div>

      <div class="action-row">

        <a href="profile.php" class="cancel-btn">
          Cancel
        </a>

        <button type="button"
                class="save-btn"
                id="saveEditedPhoto">
          <i class="fa-solid fa-check"></i>
          Save Edited Photo
        </button>

      </div>

      <div class="hint">
        फोटो को circle frame के अंदर सही position में लाकर Zoom/Rotate करें।
        Save करने पर edited photo आपकी current profile photo बनेगी
      </div>

    </form>

  </div>
</div>

<script>
(function(){

  const canvas=document.getElementById('editorCanvas');
  const ctx=canvas.getContext('2d');
  const area=document.getElementById('cropArea');
  const imageData=document.getElementById('imageData');

  const img=new Image();
  img.crossOrigin='anonymous';
  img.src=<?php echo json_encode($photo); ?>;

  let zoom=1;
  let rotation=0;
  let offsetX=0;
  let offsetY=0;

  let drag=false;
  let startX=0;
  let startY=0;

  function resizeCanvas(){
    const rect=area.getBoundingClientRect();
    const dpr=Math.min(window.devicePixelRatio || 1,2);

    canvas.width=Math.round(rect.width*dpr);
    canvas.height=Math.round(rect.height*dpr);

    canvas.style.width=rect.width+'px';
    canvas.style.height=rect.height+'px';

    draw();
  }

  function draw(){

    const w=canvas.width;
    const h=canvas.height;

    ctx.clearRect(0,0,w,h);

    ctx.fillStyle='#cfd5dd';
    ctx.fillRect(0,0,w,h);

    if(!img.complete || !img.naturalWidth){
      return;
    }

    const baseScale=Math.max(
      w/img.naturalWidth,
      h/img.naturalHeight
    );

    const scale=baseScale*zoom;

    ctx.save();

    ctx.translate(
      w/2 + offsetX,
      h/2 + offsetY
    );

    ctx.rotate(
      rotation*Math.PI/180
    );

    ctx.drawImage(
      img,
      -(img.naturalWidth*scale)/2,
      -(img.naturalHeight*scale)/2,
      img.naturalWidth*scale,
      img.naturalHeight*scale
    );

    ctx.restore();
  }

  img.onload=function(){
    resizeCanvas();
  };

  window.addEventListener('resize',resizeCanvas);

  document.getElementById('zoomIn').addEventListener(
    'click',
    function(){
      zoom=Math.min(4,zoom+0.15);
      draw();
    }
  );

  document.getElementById('zoomOut').addEventListener(
    'click',
    function(){
      zoom=Math.max(1,zoom-0.15);
      draw();
    }
  );

  document.getElementById('rotateLeft').addEventListener(
    'click',
    function(){
      rotation-=90;
      draw();
    }
  );

  document.getElementById('rotateRight').addEventListener(
    'click',
    function(){
      rotation+=90;
      draw();
    }
  );

  document.getElementById('resetEdit').addEventListener(
    'click',
    function(){
      zoom=1;
      rotation=0;
      offsetX=0;
      offsetY=0;
      draw();
    }
  );

  function pointerStart(clientX,clientY){
    drag=true;
    startX=clientX;
    startY=clientY;
  }

  function pointerMove(clientX,clientY){

    if(!drag) return;

    const dx=clientX-startX;
    const dy=clientY-startY;

    offsetX+=dx*(window.devicePixelRatio || 1);
    offsetY+=dy*(window.devicePixelRatio || 1);

    startX=clientX;
    startY=clientY;

    draw();
  }

  function pointerEnd(){
    drag=false;
  }

  canvas.addEventListener(
    'mousedown',
    function(e){
      pointerStart(e.clientX,e.clientY);
    }
  );

  window.addEventListener(
    'mousemove',
    function(e){
      pointerMove(e.clientX,e.clientY);
    }
  );

  window.addEventListener(
    'mouseup',
    pointerEnd
  );

  canvas.addEventListener(
    'touchstart',
    function(e){
      if(e.touches.length===1){
        pointerStart(
          e.touches[0].clientX,
          e.touches[0].clientY
        );
      }
    },
    {passive:true}
  );

  window.addEventListener(
    'touchmove',
    function(e){
      if(e.touches.length===1 && drag){
        pointerMove(
          e.touches[0].clientX,
          e.touches[0].clientY
        );
      }
    },
    {passive:true}
  );

  window.addEventListener(
    'touchend',
    pointerEnd
  );

  document.getElementById('saveEditedPhoto').addEventListener(
    'click',
    function(){

      if(!img.complete || !img.naturalWidth){
        alert('Photo अभी load नहीं हुई।');
        return;
      }

      /*
       * Send high quality JPEG data to PHP.
       * Backend will validate student session and save
       * it as the new profile photo.
       */
      imageData.value=canvas.toDataURL(
        'image/jpeg',
        0.92
      );

      document.getElementById('saveEditedPhoto').disabled=true;
      document.getElementById('editForm').submit();

    }
  );

})();
</script>

</body>
</html>
