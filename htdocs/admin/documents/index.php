<?php
error_reporting(E_ALL); ini_set("display_errors",1);
session_start();
if(!isset($_SESSION["admin_id"])){ header("Location:../login.php"); exit; }
require_once("../../config.php");
$total=$conn->query("SELECT COUNT(*) FROM documents")->fetchColumn();
$pending=$conn->query("SELECT COUNT(*) FROM documents WHERE status='Pending'")->fetchColumn();
$approved=$conn->query("SELECT COUNT(*) FROM documents WHERE status='Approved'")->fetchColumn();
$rejected=$conn->query("SELECT COUNT(*) FROM documents WHERE status='Rejected'")->fetchColumn();
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Document Management</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<style>body{background:#f4f7fb}.header{background:linear-gradient(135deg,#0d6efd,#2563eb);color:#fff;padding:22px;border-radius:0 0 20px 20px}.cardx{border:none;border-radius:18px;box-shadow:0 6px 18px rgba(0,0,0,.08)}.icon{font-size:40px}.menu{text-decoration:none;color:#222}</style>
</head><body>
<div class="header"><div class="container"><h2><i class="fa fa-folder-tree"></i> Document Management</h2><p>Manage Student Documents</p></div></div>
<div class="container py-4">
<div class="row g-3">
<div class="col-md-3"><div class="card cardx p-3 text-center"><div class="icon text-primary"><i class="fa fa-folder"></i></div><h3><?=$total?></h3>Total Documents</div></div>
<div class="col-md-3"><div class="card cardx p-3 text-center"><div class="icon text-warning"><i class="fa fa-clock"></i></div><h3><?=$pending?></h3>Pending</div></div>
<div class="col-md-3"><div class="card cardx p-3 text-center"><div class="icon text-success"><i class="fa fa-circle-check"></i></div><h3><?=$approved?></h3>Approved</div></div>
<div class="col-md-3"><div class="card cardx p-3 text-center"><div class="icon text-danger"><i class="fa fa-circle-xmark"></i></div><h3><?=$rejected?></h3>Rejected</div></div>
</div>
<div class="row mt-4 g-4">
<div class="col-md-4"><a class="menu" href="upload_document.php"><div class="card cardx p-4 text-center"><div class="icon text-primary"><i class="fa fa-cloud-arrow-up"></i></div><h5>Upload Document</h5></div></a></div>
<div class="col-md-4"><a class="menu" href="all_documents.php"><div class="card cardx p-4 text-center"><div class="icon text-success"><i class="fa fa-folder-open"></i></div><h5>All Documents</h5></div></a></div>
<div class="col-md-4"><a class="menu" href="permissions.php"><div class="card cardx p-4 text-center"><div class="icon text-danger"><i class="fa fa-user-lock"></i></div><h5>Student Permission</h5></div></a></div>
</div>
<div class="card cardx mt-4"><div class="card-body"><h5>Document Module</h5><p>Only PDF, JPG, JPEG and PNG files are allowed. Maximum upload size is 3 MB.</p></div></div>
<div class="text-center mt-4"><a href="../dashboard.php" class="btn btn-secondary">Back to Dashboard</a></div>
</div></body></html>