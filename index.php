<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion Académique des Étudiants</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1e40af;
            --secondary: #64748b;
            --accent: #3b82f6;
            --light: #f8fafc;
            --dark: #1e293b;
            --gray: #64748b;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --radius: 12px;
            --shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: "Inter", "Segoe UI", Roboto, sans-serif;
            background: var(--light);
            color: var(--dark);
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* ===== NAVBAR ===== */
        .navbar {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 15px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.05);
            transition: var(--transition);
        }

        .navbar.scrolled {
            padding: 10px 40px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 22px;
            font-weight: 700;
            color: var(--dark);
        }

        .logo i {
            color: var(--primary);
            font-size: 28px;
        }

        .nav-links {
            display: flex;
            gap: 10px;
        }

        .navbar a {
            color: var(--dark);
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 500;
            transition: var(--transition);
            position: relative;
        }

        .navbar a:hover {
            color: var(--primary);
            background: rgba(37, 99, 235, 0.1);
        }

        .navbar a.active {
            color: var(--primary);
        }

        .navbar a.active::after {
            content: '';
            position: absolute;
            bottom: -5px;
            left: 50%;
            transform: translateX(-50%);
            width: 30px;
            height: 3px;
            background: var(--primary);
            border-radius: 3px;
        }

        /* ===== HERO ===== */
        .hero {
            /* 
              MODIFICATION ICI :
              Le fond est maintenant un dégradé bleu marine institutionnel.
              L'effet d'image et l'onde SVG ont été retirés pour un look plus épuré.
            */
            background: linear-gradient(135deg, #1e3a8a, #172554);
            color: white;
            padding: 120px 40px 80px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .hero-content {
            position: relative;
            z-index: 1;
            max-width: 900px;
            margin: 0 auto;
        }

        .hero h1 {
            font-size: 48px;
            margin-bottom: 20px;
            font-weight: 700;
            animation: fadeInUp 0.8s ease-out;
        }

        .hero p {
            font-size: 20px;
            max-width: 800px;
            margin: 0 auto 40px;
            opacity: 0.9;
            animation: fadeInUp 0.8s ease-out 0.2s both;
        }

        .hero-buttons {
            display: flex;
            gap: 15px;
            justify-content: center;
            animation: fadeInUp 0.8s ease-out 0.4s both;
        }

        .btn {
            display: inline-block;
            padding: 12px 30px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 16px;
            transition: var(--transition);
            border: none;
            cursor: pointer;
        }

        .btn-primary {
            background: white;
            color: var(--primary-dark); /* Assombri pour un meilleur contraste sur le fond blanc */
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        .btn-outline {
            background: transparent;
            color: white;
            border: 2px solid white;
        }

        .btn-outline:hover {
            background: white;
            color: #1e3a8a; /* Change la couleur du texte pour correspondre au fond */
        }

        /* ===== STATS ===== */
        .stats {
            background: white;
            padding: 40px;
            margin: -40px 40px 60px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            position: relative;
            z-index: 10;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 30px;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 36px;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 5px;
        }

        .stat-label {
            color: var(--gray);
            font-size: 14px;
        }

        /* ===== CONTAINER ===== */
        .container {
            padding: 0 40px 60px;
            max-width: 1200px;
            margin: auto;
        }

        .section-header {
            text-align: center;
            margin-bottom: 50px;
        }

        .section-header h2 {
            font-size: 36px;
            margin-bottom: 15px;
            color: var(--dark);
            position: relative;
            display: inline-block;
        }

        .section-header h2::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
            width: 60px;
            height: 4px;
            background: var(--primary);
            border-radius: 2px;
        }

        .section-desc {
            color: var(--gray);
            font-size: 16px;
            max-width: 700px;
            margin: 0 auto;
        }

        /* ===== CARDS ===== */
        .cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
        }

        .card {
            background: white;
            border-radius: var(--radius);
            padding: 30px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.05);
            transition: var(--transition);
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, var(--primary), var(--accent));
            transform: scaleX(0);
            transform-origin: left;
            transition: transform 0.3s ease;
        }

        .card:hover::before {
            transform: scaleX(1);
        }

        .card:hover {
            transform: translateY(-10px);
            box-shadow: var(--shadow);
        }

        .icon-wrapper {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            background: rgba(37, 99, 235, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            transition: var(--transition);
        }

        .card:hover .icon-wrapper {
            background: var(--primary);
            transform: scale(1.1);
        }

        .icon-wrapper i {
            font-size: 30px;
            color: var(--primary);
            transition: var(--transition);
        }

        .card:hover .icon-wrapper i {
            color: white;
        }

        .card h3 {
            margin: 15px 0;
            color: var(--dark);
            font-size: 20px;
            font-weight: 600;
        }

        .card p {
            font-size: 15px;
            color: var(--gray);
            margin-bottom: 20px;
            min-height: 60px;
        }

        .card a {
            display: inline-block;
            text-decoration: none;
            color: var(--primary);
            font-weight: 600;
            font-size: 15px;
            position: relative;
            transition: var(--transition);
        }

        .card a::after {
            content: '';
            position: absolute;
            bottom: -3px;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--primary);
            transition: width 0.3s ease;
        }

        .card:hover a::after {
            width: 100%;
        }

        /* ===== FOOTER ===== */
        footer {
            background: var(--dark);
            color: white;
            padding: 60px 40px 20px;
        }

        .footer-content {
            max-width: 1200px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 40px;
            margin-bottom: 40px;
        }

        .footer-section h3 {
            font-size: 18px;
            margin-bottom: 20px;
            position: relative;
            padding-bottom: 10px;
        }

        .footer-section h3::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 40px;
            height: 2px;
            background: var(--primary);
        }

        .footer-section p, .footer-section li {
            color: rgba(255, 255, 255, 0.7);
            margin-bottom: 10px;
            font-size: 15px;
        }

        .footer-section ul {
            list-style: none;
        }

        .footer-section a {
            color: rgba(255, 255, 255, 0.7);
            text-decoration: none;
            transition: var(--transition);
        }

        .footer-section a:hover {
            color: var(--primary);
        }

        .social-links {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }

        .social-links a {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
        }

        .social-links a:hover {
            background: var(--primary);
            transform: translateY(-3px);
        }

        .copyright {
            text-align: center;
            padding-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            color: rgba(255, 255, 255, 0.5);
            font-size: 14px;
        }

        /* ===== ANIMATIONS ===== */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 768px) {
            .navbar {
                padding: 15px 20px;
                flex-direction: column;
                gap: 15px;
            }

            .hero {
                padding: 80px 20px 60px;
            }

            .hero h1 {
                font-size: 32px;
            }

            .hero p {
                font-size: 16px;
            }

            .hero-buttons {
                flex-direction: column;
                align-items: center;
            }

            .stats {
                margin: -30px 20px 40px;
                grid-template-columns: repeat(2, 1fr);
                gap: 20px;
            }

            .container {
                padding: 0 20px 40px;
            }

            .cards {
                grid-template-columns: 1fr;
            }

            .footer-content {
                grid-template-columns: 1fr;
                text-align: center;
            }

            .footer-section h3::after {
                left: 50%;
                transform: translateX(-50%);
            }

            .social-links {
                justify-content: center;
            }
        }
    </style>
</head>
<body>

<!-- NAVBAR -->
<nav class="navbar" id="navbar">
    <div class="logo">
        <i class="fas fa-graduation-cap"></i>
        <span>Gestion Académique</span>
    </div>
    <div class="nav-links">
        <a href="index.php" class="active">Accueil</a>
        <a href="etudiants.php">Étudiants</a>
        <a href="annee_academique.php">Années</a>
        <a href="filieres.php">Filières</a>
        <a href="enseignants.php">Enseignants</a>
    </div>
</nav>

<!-- HERO -->
<section class="hero">
    <div class="hero-content">
        <h1>Plateforme de Gestion Académique</h1>
        <p>
            Système complet pour gérer les étudiants, les inscriptions,
            les modules, les notes, les absences et les résultats académiques.
        </p>
        <div class="hero-buttons">
            <a href="etudiants.php" class="btn btn-primary">Commencer</a>
            <a href="#modules" class="btn btn-outline">En savoir plus</a>
        </div>
    </div>
</section>

<!-- STATS -->
<div class="stats">
    <div class="stat-item">
        <div class="stat-number">2500+</div>
        <div class="stat-label">Étudiants</div>
    </div>
    <div class="stat-item">
        <div class="stat-number">150+</div>
        <div class="stat-label">Enseignants</div>
    </div>
    <div class="stat-item">
        <div class="stat-number">50+</div>
        <div class="stat-label">Modules</div>
    </div>
    <div class="stat-item">
        <div class="stat-number">15+</div>
        <div class="stat-label">Filières</div>
    </div>
</div>

<!-- MODULES -->
<div class="container" id="modules">
    <div class="section-header">
        <h2>Modules de l'application</h2>
        <p class="section-desc">
            Accédez rapidement à chaque module de gestion académique
        </p>
    </div>

    <div class="cards">
        <div class="card">
            <div class="icon-wrapper">
                <i class="fas fa-user-graduate"></i>
            </div>
            <h3>Étudiants</h3>
            <p>Gestion complète des étudiants : CRUD, recherche, filtres.</p>
            <a href="etudiants.php">Accéder <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="card">
            <div class="icon-wrapper">
                <i class="fas fa-file-alt"></i>
            </div>
            <h3>Inscriptions</h3>
            <p>Inscriptions des étudiants par filière et année académique.</p>
            <a href="inscriptions.php">Accéder <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="card">
            <div class="icon-wrapper">
                <i class="fas fa-calendar-alt"></i>
            </div>
            <h3>Années académiques</h3>
            <p>Gestion des années académiques et des périodes.</p>
            <a href="annee_academique.php">Accéder <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="card">
            <div class="icon-wrapper">
                <i class="fas fa-book"></i>
            </div>
            <h3>Filières</h3>
            <p>Gestion des filières, niveaux, durées et types.</p>
            <a href="filieres.php">Accéder <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="card">
            <div class="icon-wrapper">
                <i class="fas fa-folder-open"></i>
            </div>
            <h3>Modules</h3>
            <p>Gestion des modules par filière et crédits.</p>
            <a href="modules.php">Accéder <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="card">
            <div class="icon-wrapper">
                <i class="fas fa-chalkboard-teacher"></i>
            </div>
            <h3>Enseignants</h3>
            <p>Gestion des enseignants et de leurs spécialités.</p>
            <a href="enseignants.php">Accéder <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="card">
            <div class="icon-wrapper">
                <i class="fas fa-clock"></i>
            </div>
            <h3>Semestres</h3>
            <p>Organisation des semestres par année académique.</p>
            <a href="semestre.php">Accéder <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="card">
            <div class="icon-wrapper">
                <i class="fas fa-chalkboard"></i>
            </div>
            <h3>Enseignements</h3>
            <p>Affectation des enseignants aux modules et semestres.</p>
            <a href="enseignement.php">Accéder <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="card">
            <div class="icon-wrapper">
                <i class="fas fa-chart-line"></i>
            </div>
            <h3>Notes</h3>
            <p>Saisie et consultation des notes par module.</p>
            <a href="notes.php">Accéder <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="card">
            <div class="icon-wrapper">
                <i class="fas fa-user-times"></i>
            </div>
            <h3>Absences</h3>
            <p>Suivi des absences justifiées et non justifiées.</p>
            <a href="absences.php">Accéder <i class="fas fa-arrow-right"></i></a>
        </div>

        <div class="card">
            <div class="icon-wrapper">
                <i class="fas fa-trophy"></i>
            </div>
            <h3>Résultats</h3>
            <p>Décisions finales, mentions et résultats par semestre.</p>
            <a href="resultats.php">Accéder <i class="fas fa-arrow-right"></i></a>
        </div>
    </div>
</div>

<!-- FOOTER -->
<footer>
    <div class="footer-content">
        <div class="footer-section">
            <h3>À propos</h3>
            <p>Plateforme de gestion académique complète pour les établissements d'enseignement supérieur.</p>
            <div class="social-links">
                <a href="#"><i class="fab fa-facebook-f"></i></a>
                <a href="#"><i class="fab fa-twitter"></i></a>
                <a href="#"><i class="fab fa-linkedin-in"></i></a>
                <a href="#"><i class="fab fa-instagram"></i></a>
            </div>
        </div>
        
        <div class="footer-section">
            <h3>Liens rapides</h3>
            <ul>
                <li><a href="index.php">Accueil</a></li>
                <li><a href="etudiants.php">Étudiants</a></li>
                <li><a href="filieres.php">Filières</a></li>
                <li><a href="enseignants.php">Enseignants</a></li>
            </ul>
        </div>
        
        <div class="footer-section">
            <h3>Ressources</h3>
            <ul>
                <li><a href="#">Documentation</a></li>
                <li><a href="#">Tutoriels</a></li>
                <li><a href="#">FAQ</a></li>
                <li><a href="#">Support technique</a></li>
            </ul>
        </div>
        
        <div class="footer-section">
            <h3>Contact</h3>
            <p><i class="fas fa-map-marker-alt"></i> 123 Rue de l'Université, 75000 Paris</p>
            <p><i class="fas fa-phone"></i> +33 1 23 45 67 89</p>
            <p><i class="fas fa-envelope"></i> contact@gestion-academique.fr</p>
        </div>
    </div>
    
    <div class="copyright">
        © 2025 – Projet Base de Données | Réalisé par <b>Amine EL Haik </b> 
    </div>
</footer>

<script>
    // Navbar scroll effect
    window.addEventListener('scroll', function() {
        const navbar = document.getElementById('navbar');
        if (window.scrollY > 50) {
            navbar.classList.add('scrolled');
        } else {
            navbar.classList.remove('scrolled');
        }
    });

    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            document.querySelector(this.getAttribute('href')).scrollIntoView({
                behavior: 'smooth'
            });
        });
    });

    // Animate stats on scroll
    const animateValue = (element, start, end, duration) => {
        let startTimestamp = null;
        const step = (timestamp) => {
            if (!startTimestamp) startTimestamp = timestamp;
            const progress = Math.min((timestamp - startTimestamp) / duration, 1);
            element.innerHTML = Math.floor(progress * (end - start) + start) + '+';
            if (progress < 1) {
                window.requestAnimationFrame(step);
            }
        };
        window.requestAnimationFrame(step);
    };

    // Intersection Observer for stats animation
    const stats = document.querySelectorAll('.stat-number');
    const statsObserver = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                const value = entry.target.innerHTML;
                const endValue = parseInt(value);
                animateValue(entry.target, 0, endValue, 2000);
                statsObserver.unobserve(entry.target);
            }
        });
    }, { threshold: 0.5 });

    stats.forEach(stat => {
        statsObserver.observe(stat);
    });
</script>

</body>
</html>
