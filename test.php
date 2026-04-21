<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion Académique des Étudiants</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #0a0e27;
            color: #fff;
            overflow-x: hidden;
        }

        /* Animated Background */
        .bg-animation {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            background: linear-gradient(45deg, #0a0e27, #1a1f3a, #0a0e27);
            background-size: 400% 400%;
            animation: gradientShift 15s ease infinite;
        }

        .bg-animation::before {
            content: '';
            position: absolute;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.1) 1px, transparent 1px);
            background-size: 50px 50px;
            animation: moveGrid 20s linear infinite;
        }

        @keyframes gradientShift {
            0%, 100% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
        }

        @keyframes moveGrid {
            0% { transform: translate(0, 0); }
            100% { transform: translate(50px, 50px); }
        }

        /* Navbar */
        .navbar {
            background: rgba(15, 23, 42, 0.8);
            backdrop-filter: blur(10px);
            padding: 20px 50px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1000;
            border-bottom: 1px solid rgba(59, 130, 246, 0.3);
            animation: slideDown 0.8s ease;
        }

        @keyframes slideDown {
            from { transform: translateY(-100px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .navbar h2 {
            font-size: 24px;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .nav-links {
            display: flex;
            gap: 30px;
        }

        .nav-links a {
            color: #94a3b8;
            text-decoration: none;
            font-size: 15px;
            font-weight: 500;
            transition: all 0.3s;
            position: relative;
        }

        .nav-links a::after {
            content: '';
            position: absolute;
            bottom: -5px;
            left: 0;
            width: 0;
            height: 2px;
            background: linear-gradient(90deg, #3b82f6, #8b5cf6);
            transition: width 0.3s;
        }

        .nav-links a:hover {
            color: #fff;
        }

        .nav-links a:hover::after {
            width: 100%;
        }

        /* Hero Section */
        .hero {
            padding: 120px 50px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .hero::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.15) 0%, transparent 70%);
            animation: pulse 4s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 0.5; }
            50% { transform: scale(1.1); opacity: 0.8; }
        }

        .hero h1 {
            font-size: 64px;
            font-weight: 800;
            margin-bottom: 20px;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6, #ec4899);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            animation: fadeInUp 1s ease;
            position: relative;
            z-index: 1;
        }

        .hero p {
            font-size: 20px;
            color: #94a3b8;
            max-width: 700px;
            margin: 0 auto 40px;
            line-height: 1.6;
            animation: fadeInUp 1s ease 0.2s both;
            position: relative;
            z-index: 1;
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .hero-stats {
            display: flex;
            justify-content: center;
            gap: 50px;
            margin-top: 50px;
            position: relative;
            z-index: 1;
        }

        .stat {
            text-align: center;
            animation: fadeInUp 1s ease 0.4s both;
        }

        .stat-number {
            font-size: 48px;
            font-weight: 700;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .stat-label {
            font-size: 14px;
            color: #64748b;
            margin-top: 5px;
        }

        /* Container */
        .container {
            padding: 80px 50px;
            max-width: 1400px;
            margin: 0 auto;
        }

        .section-header {
            text-align: center;
            margin-bottom: 60px;
        }

        .section-header h2 {
            font-size: 42px;
            font-weight: 700;
            margin-bottom: 15px;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .section-header p {
            font-size: 16px;
            color: #64748b;
        }

        /* Cards Grid */
        .cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
        }

        .card {
            background: rgba(30, 41, 59, 0.5);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 35px;
            border: 1px solid rgba(59, 130, 246, 0.2);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
            animation: fadeInUp 0.6s ease both;
        }

        .card:nth-child(1) { animation-delay: 0.1s; }
        .card:nth-child(2) { animation-delay: 0.15s; }
        .card:nth-child(3) { animation-delay: 0.2s; }
        .card:nth-child(4) { animation-delay: 0.25s; }
        .card:nth-child(5) { animation-delay: 0.3s; }
        .card:nth-child(6) { animation-delay: 0.35s; }
        .card:nth-child(7) { animation-delay: 0.4s; }
        .card:nth-child(8) { animation-delay: 0.45s; }
        .card:nth-child(9) { animation-delay: 0.5s; }
        .card:nth-child(10) { animation-delay: 0.55s; }
        .card:nth-child(11) { animation-delay: 0.6s; }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.1), rgba(139, 92, 246, 0.1));
            opacity: 0;
            transition: opacity 0.4s;
        }

        .card:hover {
            transform: translateY(-12px) scale(1.02);
            border-color: rgba(59, 130, 246, 0.6);
            box-shadow: 0 20px 60px rgba(59, 130, 246, 0.3);
        }

        .card:hover::before {
            opacity: 1;
        }

        .icon {
            font-size: 48px;
            margin-bottom: 20px;
            display: inline-block;
            animation: bounce 2s ease-in-out infinite;
            position: relative;
            z-index: 1;
        }

        @keyframes bounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-10px); }
        }

        .card:hover .icon {
            animation: spin 0.6s ease;
        }

        @keyframes spin {
            0% { transform: rotate(0deg) scale(1); }
            50% { transform: rotate(180deg) scale(1.2); }
            100% { transform: rotate(360deg) scale(1); }
        }

        .card h3 {
            font-size: 22px;
            margin-bottom: 12px;
            color: #fff;
            position: relative;
            z-index: 1;
        }

        .card p {
            font-size: 14px;
            color: #94a3b8;
            line-height: 1.6;
            margin-bottom: 20px;
            min-height: 40px;
            position: relative;
            z-index: 1;
        }

        .card-btn {
            display: inline-block;
            padding: 12px 28px;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            color: #fff;
            text-decoration: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s;
            position: relative;
            z-index: 1;
            overflow: hidden;
        }

        .card-btn::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }

        .card-btn:hover::before {
            width: 300px;
            height: 300px;
        }

        .card-btn:hover {
            transform: scale(1.05);
            box-shadow: 0 10px 30px rgba(59, 130, 246, 0.4);
        }

        /* Footer */
        footer {
            background: rgba(15, 23, 42, 0.8);
            backdrop-filter: blur(10px);
            padding: 40px 50px;
            text-align: center;
            border-top: 1px solid rgba(59, 130, 246, 0.3);
            margin-top: 80px;
        }

        footer p {
            color: #64748b;
            font-size: 14px;
        }

        footer b {
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Floating Elements */
        .float-element {
            position: fixed;
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.3), transparent);
            pointer-events: none;
            z-index: -1;
        }

        .float-1 {
            top: 20%;
            left: 10%;
            animation: float 6s ease-in-out infinite;
        }

        .float-2 {
            top: 60%;
            right: 15%;
            animation: float 8s ease-in-out infinite reverse;
        }

        .float-3 {
            bottom: 20%;
            left: 20%;
            animation: float 7s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0) translateX(0); }
            33% { transform: translateY(-30px) translateX(20px); }
            66% { transform: translateY(20px) translateX(-20px); }
        }

        /* Responsive */
        @media (max-width: 768px) {
            .hero h1 { font-size: 36px; }
            .hero p { font-size: 16px; }
            .cards { grid-template-columns: 1fr; }
            .nav-links { gap: 15px; }
            .hero-stats { flex-direction: column; gap: 30px; }
        }
    </style>
</head>
<body>
    <!-- Background Animation -->
    <div class="bg-animation"></div>

    <!-- Floating Elements -->
    <div class="float-element float-1"></div>
    <div class="float-element float-2"></div>
    <div class="float-element float-3"></div>

    <!-- Navbar -->
    <nav class="navbar">
        <h2>🎓 Gestion Académique</h2>
        <div class="nav-links">
            <a href="index.php">Accueil</a>
            <a href="etudiants.php">Étudiants</a>
            <a href="annee_academique.php">Années</a>
            <a href="filieres.php">Filières</a>
            <a href="enseignants.php">Enseignants</a>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero">
        <h1>Gestion Académique Intelligente</h1>
        <p>
            Système innovant et complet pour gérer les étudiants, les inscriptions,
            les modules, les notes, les absences et les résultats académiques en temps réel.
        </p>
        <div class="hero-stats">
            <div class="stat">
                <div class="stat-number">11</div>
                <div class="stat-label">Modules</div>
            </div>
            <div class="stat">
                <div class="stat-number">100%</div>
                <div class="stat-label">Intégré</div>
            </div>
            <div class="stat">
                <div class="stat-number">24/7</div>
                <div class="stat-label">Disponible</div>
            </div>
        </div>
    </section>

    <!-- Modules Section -->
    <div class="container">
        <div class="section-header">
            <h2>Modules de l'Application</h2>
            <p>Explorez tous les outils de gestion académique à votre disposition</p>
        </div>

        <div class="cards">
            <div class="card">
                <div class="icon">🎓</div>
                <h3>Étudiants</h3>
                <p>Gestion complète des étudiants : CRUD, recherche avancée, filtres et statistiques.</p>
                <a href="etudiants.php" class="card-btn">Accéder</a>
            </div>

            <div class="card">
                <div class="icon">📝</div>
                <h3>Inscriptions</h3>
                <p>Inscriptions des étudiants par filière et année académique avec suivi complet.</p>
                <a href="inscriptions.php" class="card-btn">Accéder</a>
            </div>

            <div class="card">
                <div class="icon">📅</div>
                <h3>Années Académiques</h3>
                <p>Gestion des années académiques, périodes et calendriers universitaires.</p>
                <a href="annee_academique.php" class="card-btn">Accéder</a>
            </div>

            <div class="card">
                <div class="icon">📚</div>
                <h3>Filières</h3>
                <p>Gestion des filières, niveaux, durées et types de formations proposées.</p>
                <a href="filieres.php" class="card-btn">Accéder</a>
            </div>

            <div class="card">
                <div class="icon">📖</div>
                <h3>Modules</h3>
                <p>Gestion des modules par filière avec crédits, objectifs et prérequis.</p>
                <a href="modules.php" class="card-btn">Accéder</a>
            </div>

            <div class="card">
                <div class="icon">🧑‍🏫</div>
                <h3>Enseignants</h3>
                <p>Gestion des enseignants, leurs spécialités et affectations pédagogiques.</p>
                <a href="enseignants.php" class="card-btn">Accéder</a>
            </div>

            <div class="card">
                <div class="icon">⏱</div>
                <h3>Semestres</h3>
                <p>Organisation des semestres par année académique avec calendrier détaillé.</p>
                <a href="semestre.php" class="card-btn">Accéder</a>
            </div>

            <div class="card">
                <div class="icon">📘</div>
                <h3>Enseignements</h3>
                <p>Affectation des enseignants aux modules et semestres avec charge horaire.</p>
                <a href="enseignement.php" class="card-btn">Accéder</a>
            </div>

            <div class="card">
                <div class="icon">🧮</div>
                <h3>Notes</h3>
                <p>Saisie et consultation des notes par module avec calculs automatiques.</p>
                <a href="notes.php" class="card-btn">Accéder</a>
            </div>

            <div class="card">
                <div class="icon">🚫</div>
                <h3>Absences</h3>
                <p>Suivi détaillé des absences justifiées et non justifiées par étudiant.</p>
                <a href="absences.php" class="card-btn">Accéder</a>
            </div>

            <div class="card">
                <div class="icon">🏆</div>
                <h3>Résultats</h3>
                <p>Décisions finales, mentions et résultats globaux par semestre et année.</p>
                <a href="resultats.php" class="card-btn">Accéder</a>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <p>© 2025 – Projet Base de Données | Réalisé avec passion par <b>Ami Ne</b></p>
    </footer>

    <script>
        // Parallax effect on scroll
        window.addEventListener('scroll', () => {
            const scrolled = window.pageYOffset;
            const hero = document.querySelector('.hero');
            if (hero) {
                hero.style.transform = `translateY(${scrolled * 0.5}px)`;
                hero.style.opacity = 1 - scrolled / 500;
            }
        });

        // Card entrance animation on scroll
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }
            });
        }, observerOptions);

        document.querySelectorAll('.card').forEach(card => {
            card.style.opacity = '0';
            card.style.transform = 'translateY(30px)';
            observer.observe(card);
        });

        // Mouse move effect
        document.addEventListener('mousemove', (e) => {
            const floats = document.querySelectorAll('.float-element');
            floats.forEach((float, index) => {
                const speed = (index + 1) * 0.02;
                const x = (window.innerWidth - e.pageX * speed) / 100;
                const y = (window.innerHeight - e.pageY * speed) / 100;
                float.style.transform = `translate(${x}px, ${y}px)`;
            });
        });
    </script>
</body>
</html>
