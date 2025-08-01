<?php
    // PHP code for handling form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action']) && $_GET['action'] === 'submit') {
        // Database connection
        $servername = "localhost";
        $username = "root"; // Replace with your database username
        $password = ""; // Replace with your database password
        $dbname = "roadsafe database";

        // Create connection
        $conn = new mysqli($servername, $username, $password, $dbname);

        // Check connection
        if ($conn->connect_error) {
            die(json_encode(['error' => 'Connection failed: ' . $conn->connect_error]));
        }

        // Get POST data
        $data = json_decode($_POST['data'], true);

        // Prepare SQL statement
        $stmt = $conn->prepare("INSERT INTO reports (
            latitude, 
            longitude, 
            address, 
            report_type, 
            severity, 
            description, 
            reporter_name, 
            reporter_email, 
            allow_contact,
            status,
            created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())");

        if (!$stmt) {
            die(json_encode(['error' => 'Prepare failed: ' . $conn->error]));
        }

        // Bind parameters
        $stmt->bind_param(
            "ddsssssss",
            $data['location']['lat'],
            $data['location']['lng'],
            $data['location']['address'],
            $data['details']['type'],
            $data['details']['severity'],
            $data['details']['description'],
            $data['reporter']['name'],
            $data['reporter']['email'],
            $data['reporter']['allowContact']
        );

        // Execute and respond
        if ($stmt->execute()) {
            $report_id = $stmt->insert_id;
            
            // Handle file uploads
            $upload_dir = 'uploads/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            // Process main photo
            if (isset($_FILES['photo'])) {
                $photo_name = 'report_' . $report_id . '_main.' . pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
                $photo_path = $upload_dir . $photo_name;
                move_uploaded_file($_FILES['photo']['tmp_name'], $photo_path);
                
                // Update database with photo path
                $conn->query("UPDATE reports SET photo_path = '$photo_path' WHERE id = $report_id");
            }
            
            // Process additional photos
            $additional_photos = [];
            foreach ($_FILES as $key => $file) {
                if (strpos($key, 'additionalPhoto') === 0) {
                    $photo_name = 'report_' . $report_id . '_' . substr($key, 15) . '.' . pathinfo($file['name'], PATHINFO_EXTENSION);
                    $photo_path = $upload_dir . $photo_name;
                    if (move_uploaded_file($file['tmp_name'], $photo_path)) {
                        $additional_photos[] = $photo_path;
                    }
                }
            }
            
            // Store additional photos paths if any
            if (!empty($additional_photos)) {
                $additional_photos_json = json_encode($additional_photos);
                $conn->query("UPDATE reports SET additional_photos = '$additional_photos_json' WHERE id = $report_id");
            }
            
            echo json_encode(['success' => true, 'message' => 'Report submitted successfully']);
        } else {
            echo json_encode(['error' => 'Execute failed: ' . $stmt->error]);
        }

        $stmt->close();
        $conn->close();
        exit();
    }

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Road Issue | RoadSafe</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.7.1/dist/leaflet.css" />
    <style>
        body {
            background-color: #e6f0ff;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }
        #map-container {
            width: 100vw;
            height: 60vh;
            position: relative;
            left: 50%;
            right: 50%;
            margin-left: -50vw;
            margin-right: -50vw;
        }
        #map {
            height: 100%;
            width: 100%;
        }
        .location-marker {
            background-color: #0d6efd;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            border: 3px solid white;
            box-shadow: 0 0 5px rgba(0,0,0,0.5);
        }
        .photo-preview {
            max-width: 100%;
            max-height: 200px;
            margin-top: 10px;
            display: none;
        }
        .required-field::after {
            content: " *";
            color: red;
        }
          .card {
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            border: none;
            margin: 30px auto; /* Added proper margin below the map */
            background: rgb(105, 203, 241); /* Removed transparency */
        }
        .card-header {
            background-color: #3281f8 !important;
        }
        .form-container {
            max-width: 800px;
            margin: 0 auto;
        }
        @media (max-width: 768px) {
            #map-container {
                height: 40vh;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="index.html">RoadSafe</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="index.html">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="report.html">Report Issue</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="myreports.html">My Reports</a>
                    </li>
                </ul>
                <div class="d-flex">
                    <a href="signup.html"><button class="btn btn-outline-light me-2">Register</button></a>
                    <a href="login.html"><button class="btn btn-light">Signin</button></a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Full-width map container -->
    <div id="map-container">
        <div id="map"></div>
    </div>

    <!-- Form container -->
    <div class="container form-container">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h3 class="mb-0">Report Road Issue</h3>
            </div>
            <div class="card-body">
                <form id="reportForm">
                    <h5 class="mb-3">1. Select Location</h5>
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i> Click on the map to mark the exact location of the issue
                    </div>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="latitude" class="form-label required-field">Latitude</label>
                            <input type="text" class="form-control" id="latitude" required readonly>
                        </div>
                        <div class="col-md-6">
                            <label for="longitude" class="form-label required-field">Longitude</label>
                            <input type="text" class="form-control" id="longitude" required readonly>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="address" class="form-label">Nearby Address/Landmark</label>
                        <input type="text" class="form-control" id="address" placeholder="e.g. Near City Square, Opposite ABC Mall">
                    </div>

                    <hr class="my-4">
                    <h5 class="mb-3">2. Issue Details</h5>
                    <div class="mb-3">
                        <label for="conditionType" class="form-label required-field">Condition Type</label>
                        <select class="form-select" id="conditionType" required>
                            <option value="">Select condition type</option>
                            <option value="pothole">Pothole</option>
                            <option value="flooding">Flooding</option>
                            <option value="crack">Road Crack</option>
                            <option value="construction">Construction Zone</option>
                            <option value="accident">Accident</option>
                            <option value="debris">Debris on Road</option>
                            <option value="signage">Missing/Damaged Signage</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="severity" class="form-label required-field">Severity</label>
                        <select class="form-select" id="severity" required>
                            <option value="">Select severity level</option>
                            <option value="low">Low - Minor inconvenience</option>
                            <option value="medium">Medium - Significant impact</option>
                            <option value="high">High - Dangerous condition</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label required-field">Description</label>
                        <textarea class="form-control" id="description" rows="4" required 
                            placeholder="Please describe the issue in detail (size, impact, etc.)"></textarea>
                    </div>

                    <hr class="my-4">
                    <h5 class="mb-3">3. Add Visual Evidence</h5>
                    <div class="mb-3">
                        <label for="photo" class="form-label">Upload Photo</label>
                        <input class="form-control" type="file" id="photo" accept="image/*">
                        <img id="photoPreview" class="photo-preview" alt="Photo preview">
                    </div>
                    <div class="mb-3">
                        <label for="additionalPhotos" class="form-label">Additional Photos (Optional)</label>
                        <input class="form-control" type="file" id="additionalPhotos" accept="image/*" multiple>
                        <div id="additionalPreviews" class="mt-2"></div>
                    </div>

                    <hr class="my-4">
                    <h5 class="mb-3">4. Your Contact Information</h5>
                    <div class="mb-3">
                        <label for="reporterName" class="form-label">Your Name (Optional)</label>
                        <input type="text" class="form-control" id="reporterName">
                    </div>
                    <div class="mb-3">
                        <label for="reporterEmail" class="form-label">Email (Optional)</label>
                        <input type="email" class="form-control" id="reporterEmail" placeholder="For status updates">
                    </div>
                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" id="allowContact">
                        <label class="form-check-label" for="allowContact">Authorities may contact me for more information</label>
                    </div>

                    <div class="d-grid gap-2 mt-4">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="bi bi-send"></i> Submit Report
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <footer class="bg-dark text-white py-4 mt-5">
        <div class="container">
            <div class="row">
                <div class="col-md-4">
                    <h5>RoadSafe</h5>
                    <p>Helping communities report and track road conditions for quick and safer travels.</p>
                </div>
                <div class="col-md-4">
                    <h5>Quick Links</h5>
                    <ul class="list-unstyled">
                        <li><a href="#" class="text-white">About Us</a></li>
                        <li><a href="#" class="text-white">Contact</a></li>
                        <li><a href="#" class="text-white">Privacy Policy</a></li>
                    </ul>
                </div>
                <div class="col-md-4">
                    <h5>Download App</h5>
                    <div class="d-flex gap-2">
                        <button class="btn btn-outline-light btn-sm">
                            <i class="bi bi-apple"></i> App Store
                        </button>
                        <button class="btn btn-outline-light btn-sm">
                            <i class="bi bi-google-play"></i> Play Store
                        </button>
                    </div>
                </div>
            </div>
            <hr>
            <div class="text-center">
                <small>&copy; 2025 RoadSafe. All rights reserved.</small>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/leaflet@1.7.1/dist/leaflet.js"></script>
    <script>
        // Initialize map centered on Nairobi
        const map = L.map('map').setView([-1.286389, 36.817223], 13);
        
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);

        // Marker for the reported location
        let locationMarker = null;

        // Handle map clicks to set location
        map.on('click', function(e) {
            const { lat, lng } = e.latlng;
            
            // Update the form fields
            document.getElementById('latitude').value = lat.toFixed(6);
            document.getElementById('longitude').value = lng.toFixed(6);
            
            // Update or create the marker
            if (locationMarker) {
                locationMarker.setLatLng(e.latlng);
            } else {
                locationMarker = L.marker(e.latlng, {
                    icon: L.divIcon({
                        className: 'location-marker',
                        iconSize: [20, 20]
                    })
                }).addTo(map);
            }
        });

        // Photo preview functionality
        document.getElementById('photo').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(event) {
                    const preview = document.getElementById('photoPreview');
                    preview.src = event.target.result;
                    preview.style.display = 'block';
                };
                reader.readAsDataURL(file);
            }
        });

        // Additional photos preview
        document.getElementById('additionalPhotos').addEventListener('change', function(e) {
            const files = e.target.files;
            const previewContainer = document.getElementById('additionalPreviews');
            previewContainer.innerHTML = '';
            
            if (files.length > 0) {
                previewContainer.innerHTML = '<p class="small mb-2">Preview of selected photos:</p>';
                
                Array.from(files).forEach(file => {
                    const reader = new FileReader();
                    reader.onload = function(event) {
                        const preview = document.createElement('img');
                        preview.src = event.target.result;
                        preview.style.maxWidth = '100px';
                        preview.style.maxHeight = '100px';
                        preview.style.marginRight = '5px';
                        preview.style.marginBottom = '5px';
                        previewContainer.appendChild(preview);
                    };
                    reader.readAsDataURL(file);
                });
            }
        });

        // Form submission handler
        document.getElementById('reportForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            // Basic validation
            if (!document.getElementById('latitude').value || !document.getElementById('longitude').value) {
                alert('Please select a location on the map');
                return;
            }
            
            // Gather form data
            const formData = {
                location: {
                    lat: document.getElementById('latitude').value,
                    lng: document.getElementById('longitude').value,
                    address: document.getElementById('address').value
                },
                details: {
                    type: document.getElementById('conditionType').value,
                    severity: document.getElementById('severity').value,
                    description: document.getElementById('description').value
                },
                reporter: {
                    name: document.getElementById('reporterName').value,
                    email: document.getElementById('reporterEmail').value,
                    allowContact: document.getElementById('allowContact').checked
                }
            };
            
            // In a real app, you would send this data to your backend
            console.log('Form data:', formData);
            
            // Show success message
            alert('Thank you for your report! Your submission has been received and will be reviewed by authorities.');
            
            // Reset form
            this.reset();
            document.getElementById('photoPreview').style.display = 'none';
            document.getElementById('additionalPreviews').innerHTML = '';
            if (locationMarker) {
                map.removeLayer(locationMarker);
                locationMarker = null;
            }
        });

        // Try to get user's current location
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                (position) => {
                    const { latitude, longitude } = position.coords;
                    map.setView([latitude, longitude], 15);
                },
                (error) => {
                    console.log('Geolocation error:', error);
                }
            );
        }
    </script>
</body>
</html>
?>