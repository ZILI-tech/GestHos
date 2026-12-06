<?php

namespace Database\Seeders;

use App\Models\CimCode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Référentiel CIM-11 : sélection des pathologies et motifs les plus fréquents en milieu hospitalier
 * (Afrique de l'Ouest), avec libellés français et mots-clés de recherche.
 * Ce n'est pas la nomenclature OMS complète : le médecin peut toujours saisir un code libre.
 */
class CimCodeSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            // ---- 01 Maladies infectieuses et parasitaires
            ['1A00', 'Choléra', 'Maladies infectieuses', 'diarrhee aqueuse, vibrio, epidemie'],
            ['1A07', 'Fièvre typhoïde', 'Maladies infectieuses', 'salmonella typhi, typhoide, fievre prolongee'],
            ['1A32', 'Giardiase', 'Maladies infectieuses', 'giardia, diarrhee parasitaire'],
            ['1A36', 'Amibiase', 'Maladies infectieuses', 'amibe, dysenterie amibienne, entamoeba'],
            ['1A40', 'Shigellose', 'Maladies infectieuses', 'dysenterie bacillaire, diarrhee sanglante'],
            ['1A4Z', 'Gastro-entérite infectieuse, sans précision', 'Maladies infectieuses', 'gastro, diarrhee infectieuse, vomissements, gastroenterite'],
            ['1A61', 'Syphilis précoce', 'Maladies infectieuses', 'ist, chancre, treponema'],
            ['1A70', 'Infection gonococcique', 'Maladies infectieuses', 'gonorrhee, blennorragie, ist, ecoulement uretral'],
            ['1B10', 'Tuberculose de l\'appareil respiratoire', 'Maladies infectieuses', 'tuberculose pulmonaire, tb, bk, toux chronique, hemoptysie'],
            ['1B70', 'Cellulite bactérienne', 'Maladies infectieuses', 'erysipele, infection cutanee, dermohypodermite'],
            ['1B72', 'Impétigo', 'Maladies infectieuses', 'infection cutanee enfant, croutes'],
            ['1C13', 'Tétanos', 'Maladies infectieuses', 'trismus, contractures, plaie souillee'],
            ['1C23', 'Trachome', 'Maladies infectieuses', 'conjonctivite chronique, cecite'],
            ['1C60', 'Maladie à VIH sans mention de tuberculose ni de paludisme', 'Maladies infectieuses', 'vih, sida, hiv, immunodepression'],
            ['1C61', 'Maladie à VIH avec tuberculose', 'Maladies infectieuses', 'vih, sida, tuberculose, co-infection'],
            ['1C62', 'Maladie à VIH avec paludisme', 'Maladies infectieuses', 'vih, sida, paludisme, co-infection'],
            ['1C82', 'Rage', 'Maladies infectieuses', 'morsure de chien, hydrophobie'],
            ['1D01', 'Méningite bactérienne', 'Maladies infectieuses', 'meningite, raideur de la nuque, meningocoque, pneumocoque'],
            ['1D02', 'Méningite virale', 'Maladies infectieuses', 'meningite, raideur de la nuque'],
            ['1D20', 'Dengue', 'Maladies infectieuses', 'fievre dengue, arbovirose, moustique aedes'],
            ['1D47', 'Fièvre jaune', 'Maladies infectieuses', 'ictere febrile, arbovirose, vaccination'],
            ['1D80', 'Oreillons', 'Maladies infectieuses', 'parotidite, enfant'],
            ['1E30', 'Grippe, virus identifié', 'Maladies infectieuses', 'grippe, influenza, syndrome grippal'],
            ['1E32', 'Grippe, virus non identifié', 'Maladies infectieuses', 'grippe, syndrome grippal, fievre, courbatures'],
            ['1E50.0', 'Hépatite A aiguë', 'Maladies infectieuses', 'hepatite, ictere, jaunisse'],
            ['1E50.1', 'Hépatite B aiguë', 'Maladies infectieuses', 'hepatite b, ictere, vhb'],
            ['1E51.0', 'Hépatite B chronique', 'Maladies infectieuses', 'hepatite b chronique, porteur, vhb'],
            ['1E50.2', 'Hépatite C aiguë', 'Maladies infectieuses', 'hepatite c, vhc'],
            ['1E90', 'Varicelle', 'Maladies infectieuses', 'vesicules, enfant, eruption'],
            ['1E91', 'Zona', 'Maladies infectieuses', 'herpes zoster, douleur, vesicules'],
            ['1F03', 'Rougeole', 'Maladies infectieuses', 'eruption, fievre, enfant, koplik'],
            ['1F23', 'Candidose', 'Maladies infectieuses', 'mycose, muguet, candida, vaginite'],
            ['1F28', 'Dermatophytose', 'Maladies infectieuses', 'teigne, mycose de la peau, tinea, champignon'],
            ['1F40', 'Paludisme à Plasmodium falciparum', 'Maladies infectieuses', 'palu, malaria, fievre, frissons, goutte epaisse, tdr'],
            ['1F41', 'Paludisme à Plasmodium vivax', 'Maladies infectieuses', 'palu, malaria, vivax'],
            ['1F45', 'Paludisme, sans précision', 'Maladies infectieuses', 'palu, malaria, acces palustre, fievre'],
            ['1F40.0', 'Paludisme à Plasmodium falciparum avec complications cérébrales', 'Maladies infectieuses', 'neuropaludisme, palu grave, coma, convulsions'],
            ['1F57', 'Toxoplasmose', 'Maladies infectieuses', 'grossesse, toxo'],
            ['1F62', 'Ascaridiose', 'Maladies infectieuses', 'vers intestinaux, ascaris, parasitose'],
            ['1F86', 'Schistosomiase', 'Maladies infectieuses', 'bilharziose, hematurie, eau douce'],
            ['1G04', 'Gale', 'Maladies infectieuses', 'scabiose, demangeaisons nocturnes, sarcopte'],
            ['1G40', 'Sepsis', 'Maladies infectieuses', 'septicemie, choc septique, infection generalisee'],
            ['RA01', 'COVID-19', 'Maladies infectieuses', 'coronavirus, sars-cov-2, covid'],
            // ---- 02 Tumeurs
            ['2B72', 'Tumeur maligne de l\'estomac', 'Tumeurs', 'cancer gastrique, cancer estomac'],
            ['2B90', 'Tumeur maligne du côlon', 'Tumeurs', 'cancer colorectal, cancer colon'],
            ['2C12', 'Tumeur maligne du foie', 'Tumeurs', 'cancer du foie, hepatocarcinome, chc'],
            ['2C60', 'Tumeur maligne du sein', 'Tumeurs', 'cancer du sein, nodule mammaire'],
            ['2C77', 'Tumeur maligne du col de l\'utérus', 'Tumeurs', 'cancer du col, hpv, frottis'],
            ['2C82', 'Tumeur maligne de la prostate', 'Tumeurs', 'cancer prostate, psa'],
            // ---- 03 Sang
            ['3A00', 'Anémie par carence en fer', 'Sang', 'anemie ferriprive, fer, paleur, fatigue'],
            ['3A50', 'Thalassémie', 'Sang', 'anemie hereditaire'],
            ['3A51', 'Drépanocytose', 'Sang', 'sicklemie, anemie falciforme, crise vaso-occlusive, ss, sc'],
            ['3A9Z', 'Anémie, sans précision', 'Sang', 'anemie, hemoglobine basse, paleur'],
            // ---- 04 Immunité
            ['4A84', 'Anaphylaxie', 'Immunité', 'choc anaphylactique, allergie grave, oedeme de quincke'],
            // ---- 05 Endocrinologie, nutrition
            ['5A00', 'Hypothyroïdie', 'Endocrinologie', 'thyroide, tsh elevee, fatigue'],
            ['5A02', 'Hyperthyroïdie', 'Endocrinologie', 'thyroide, basedow, goitre, palpitations'],
            ['5A10', 'Diabète sucré de type 1', 'Endocrinologie', 'diabete insulinodependant, glycemie, insuline'],
            ['5A11', 'Diabète sucré de type 2', 'Endocrinologie', 'diabete, glycemie, hyperglycemie, hba1c'],
            ['5A22', 'Hypoglycémie', 'Endocrinologie', 'malaise, sueurs, glycemie basse'],
            ['5B52', 'Malnutrition aiguë du nourrisson, de l\'enfant ou de l\'adolescent', 'Nutrition', 'malnutrition, mas, mam, kwashiorkor, marasme, perimetre brachial'],
            ['5B54', 'Insuffisance pondérale de l\'adulte', 'Nutrition', 'maigreur, denutrition, imc bas'],
            ['5B81', 'Obésité', 'Nutrition', 'surpoids, imc eleve'],
            ['5C70', 'Déshydratation', 'Nutrition', 'deshydratation, diarrhee, plis cutane, soif'],
            // ---- 06-07 Santé mentale, sommeil
            ['6A20', 'Schizophrénie', 'Santé mentale', 'psychose, delire, hallucinations'],
            ['6A70', 'Épisode dépressif', 'Santé mentale', 'depression, tristesse, idees noires'],
            ['6B00', 'Trouble anxieux généralisé', 'Santé mentale', 'anxiete, angoisse, stress'],
            ['6C40.2', 'Dépendance à l\'alcool', 'Santé mentale', 'alcoolisme, ethylisme, sevrage'],
            ['6D80', 'Démence due à la maladie d\'Alzheimer', 'Santé mentale', 'alzheimer, troubles de la memoire, personne agee'],
            ['7A00', 'Insomnie chronique', 'Sommeil', 'insomnie, troubles du sommeil'],
            // ---- 08 Neurologie
            ['8A00', 'Maladie de Parkinson', 'Neurologie', 'tremblements, rigidite'],
            ['8A6Z', 'Épilepsie, sans précision', 'Neurologie', 'epilepsie, crise convulsive, convulsions'],
            ['8A80', 'Migraine', 'Neurologie', 'cephalees, mal de tete, migraine'],
            ['8A81', 'Céphalée de tension', 'Neurologie', 'mal de tete, cephalee, stress'],
            ['8B00', 'Hémorragie intracérébrale', 'Neurologie', 'avc hemorragique, accident vasculaire cerebral'],
            ['8B11', 'Accident vasculaire cérébral ischémique', 'Neurologie', 'avc, hemiplegie, paralysie, bouche tordue'],
            ['8B20', 'Accident vasculaire cérébral, ischémique ou hémorragique non précisé', 'Neurologie', 'avc, attaque cerebrale, hemiplegie'],
            ['8D20', 'Paralysie cérébrale', 'Neurologie', 'imc, infirmite motrice cerebrale, enfant'],
            // ---- 09-10 Œil, oreille
            ['9A60', 'Conjonctivite', 'Ophtalmologie', 'oeil rouge, yeux rouges, secretions'],
            ['9B10', 'Cataracte', 'Ophtalmologie', 'baisse de la vue, cristallin, personne agee'],
            ['9C61', 'Glaucome', 'Ophtalmologie', 'tension oculaire, perte du champ visuel'],
            ['9D00', 'Trouble de la réfraction', 'Ophtalmologie', 'myopie, hypermetropie, astigmatisme, lunettes'],
            ['AB00', 'Otite moyenne aiguë', 'ORL', 'otite, douleur oreille, enfant, otalgie'],
            // ---- 11 Cardiovasculaire
            ['BA00', 'Hypertension artérielle essentielle', 'Cardiologie', 'hta, hypertension, tension elevee'],
            ['BA01', 'Cardiopathie hypertensive', 'Cardiologie', 'hta, coeur, insuffisance cardiaque hypertensive'],
            ['BA40', 'Angine de poitrine', 'Cardiologie', 'angor, douleur thoracique effort'],
            ['BA41', 'Infarctus aigu du myocarde', 'Cardiologie', 'infarctus, crise cardiaque, douleur thoracique, idm, sca'],
            ['BB00', 'Embolie pulmonaire', 'Cardiologie', 'dyspnee brutale, phlebite, douleur thoracique'],
            ['BC43', 'Cardiomyopathie dilatée', 'Cardiologie', 'coeur dilate, insuffisance cardiaque'],
            ['BC81', 'Fibrillation atriale', 'Cardiologie', 'arythmie, palpitations, fa, pouls irregulier'],
            ['BD10', 'Insuffisance cardiaque congestive', 'Cardiologie', 'insuffisance cardiaque, oedemes, dyspnee, ic'],
            ['BD71', 'Thrombose veineuse profonde des membres inférieurs', 'Cardiologie', 'phlebite, tvp, jambe gonflee'],
            ['BD74', 'Varices des membres inférieurs', 'Cardiologie', 'varices, jambes lourdes'],
            ['MC82', 'Arrêt cardiaque', 'Cardiologie', 'arret cardiorespiratoire, reanimation, acr'],
            ['MG40', 'Choc', 'Cardiologie', 'etat de choc, hypotension, collapsus'],
            // ---- 12 Respiratoire
            ['CA00', 'Rhinopharyngite aiguë', 'Pneumologie / ORL', 'rhume, nez qui coule, rhinite'],
            ['CA01', 'Sinusite aiguë', 'Pneumologie / ORL', 'sinusite, douleur faciale, nez bouche'],
            ['CA02', 'Pharyngite aiguë', 'Pneumologie / ORL', 'mal de gorge, pharyngite'],
            ['CA03', 'Amygdalite aiguë', 'Pneumologie / ORL', 'angine, amygdales, mal de gorge, fievre'],
            ['CA08.0', 'Rhinite allergique', 'Pneumologie / ORL', 'allergie, eternuements, rhume des foins'],
            ['CA22', 'Bronchopneumopathie chronique obstructive', 'Pneumologie', 'bpco, bronchite chronique, emphyseme, tabac'],
            ['CA23', 'Asthme', 'Pneumologie', 'crise d asthme, sifflements, dyspnee, ventoline'],
            ['CA40', 'Pneumonie', 'Pneumologie', 'pneumopathie, infection pulmonaire, toux, fievre, crepitants'],
            ['CA42', 'Bronchite aiguë', 'Pneumologie', 'bronchite, toux, expectorations'],
            ['CB27', 'Épanchement pleural', 'Pneumologie', 'pleuresie, liquide pleural, dyspnee'],
            // ---- 13 Digestif
            ['DA08', 'Carie dentaire', 'Odontologie', 'dent, carie, douleur dentaire, rage de dent'],
            ['DA22', 'Reflux gastro-œsophagien', 'Gastro-entérologie', 'rgo, brulures, remontees acides, pyrosis'],
            ['DA42', 'Gastrite', 'Gastro-entérologie', 'douleur epigastrique, brulure estomac, gastrite'],
            ['DA60', 'Ulcère gastrique', 'Gastro-entérologie', 'ulcere estomac, helicobacter, douleur epigastrique'],
            ['DA63', 'Ulcère duodénal', 'Gastro-entérologie', 'ulcere duodenum, helicobacter'],
            ['DA91', 'Occlusion intestinale', 'Gastro-entérologie', 'occlusion, arret des matieres, vomissements, ballonnement'],
            ['DB10', 'Appendicite aiguë', 'Chirurgie', 'appendicite, douleur fosse iliaque droite, mc burney'],
            ['DB60', 'Hémorroïdes', 'Gastro-entérologie', 'hemorroides, rectorragies, douleur anale'],
            ['DB93', 'Cirrhose du foie', 'Gastro-entérologie', 'cirrhose, ascite, foie, alcool, hepatite'],
            ['DC11', 'Lithiase biliaire', 'Gastro-entérologie', 'calculs vesicule, colique hepatique'],
            ['DC31', 'Pancréatite aiguë', 'Gastro-entérologie', 'pancreatite, douleur abdominale, lipase'],
            ['DD50', 'Hernie inguinale', 'Chirurgie', 'hernie, tumefaction inguinale'],
            ['DD91', 'Syndrome de l\'intestin irritable', 'Gastro-entérologie', 'colopathie, ballonnements, transit'],
            ['ME05.0', 'Constipation', 'Gastro-entérologie', 'constipation, transit ralenti'],
            ['ME05.1', 'Diarrhée', 'Gastro-entérologie', 'diarrhee, selles liquides'],
            // ---- 14 Peau
            ['EA80', 'Dermatite atopique', 'Dermatologie', 'eczema, demangeaisons, peau seche, enfant'],
            ['EA90', 'Psoriasis', 'Dermatologie', 'plaques, squames'],
            ['EB05', 'Urticaire', 'Dermatologie', 'plaques rouges, demangeaisons, allergie'],
            ['ED80', 'Acné', 'Dermatologie', 'boutons, acne, adolescent'],
            // ---- 15 Ostéo-articulaire
            ['FA00', 'Gonarthrose', 'Rhumatologie', 'arthrose du genou, douleur genou, personne agee'],
            ['FA01', 'Coxarthrose', 'Rhumatologie', 'arthrose de la hanche, douleur hanche'],
            ['FA0Z', 'Arthrose, sans précision', 'Rhumatologie', 'arthrose, douleurs articulaires'],
            ['FA20', 'Polyarthrite rhumatoïde', 'Rhumatologie', 'pr, arthrite, articulations gonflees'],
            ['FA25', 'Goutte', 'Rhumatologie', 'goutte, acide urique, gros orteil, crise'],
            ['FB83', 'Ostéoporose', 'Rhumatologie', 'fragilite osseuse, fracture, menopause'],
            ['ME84.2', 'Lombalgie', 'Rhumatologie', 'mal de dos, lumbago, douleur lombaire, dos'],
            // ---- 16 Génito-urinaire
            ['GA31', 'Infertilité féminine', 'Gynécologie', 'sterilite, desir de grossesse'],
            ['GA90', 'Hyperplasie de la prostate', 'Urologie', 'adenome prostate, troubles urinaires, homme age'],
            ['GB04', 'Infertilité masculine', 'Urologie', 'sterilite, spermogramme'],
            ['GB51.0', 'Pyélonéphrite aiguë', 'Urologie', 'infection rein, fievre, douleur lombaire, urines'],
            ['GB60', 'Insuffisance rénale aiguë', 'Néphrologie', 'ira, creatinine, oligurie'],
            ['GB61', 'Maladie rénale chronique', 'Néphrologie', 'insuffisance renale chronique, irc, dialyse'],
            ['GB70', 'Lithiase urinaire', 'Urologie', 'calcul renal, colique nephretique, douleur lombaire'],
            ['GC00', 'Cystite', 'Urologie', 'infection urinaire, brulures mictionnelles, cystite'],
            ['GC08', 'Infection des voies urinaires, siège non précisé', 'Urologie', 'infection urinaire, brulures urinaires, ecbu'],
            // ---- 18 Grossesse, accouchement
            ['JA00', 'Avortement spontané', 'Obstétrique', 'fausse couche, saignement grossesse, metrorragies'],
            ['JA01', 'Grossesse extra-utérine', 'Obstétrique', 'geu, douleur pelvienne, saignement, grossesse ectopique'],
            ['JA23', 'Hypertension gestationnelle', 'Obstétrique', 'hta grossesse, tension enceinte'],
            ['JA24', 'Pré-éclampsie', 'Obstétrique', 'preeclampsie, hta grossesse, proteinurie, oedemes'],
            ['JA25', 'Éclampsie', 'Obstétrique', 'convulsions grossesse, eclampsie, urgence obstetricale'],
            ['JA60', 'Vomissements gravidiques', 'Obstétrique', 'hyperemesis, nausees grossesse, vomissements enceinte'],
            ['JA63.2', 'Diabète gestationnel', 'Obstétrique', 'diabete grossesse, glycemie enceinte'],
            ['JB20', 'Accouchement spontané unique', 'Obstétrique', 'accouchement normal, voie basse, delivrance'],
            ['JB43', 'Hémorragie du post-partum', 'Obstétrique', 'hpp, saignement apres accouchement, hemorragie delivrance'],
            ['QA40', 'Surveillance d\'une grossesse normale', 'Obstétrique', 'cpn, consultation prenatale, grossesse, suivi de grossesse'],
            ['QA21', 'Prise en charge contraceptive', 'Obstétrique', 'contraception, planning familial, pilule, implant'],
            // ---- 19 Nouveau-né
            ['KA21', 'Nouveau-né prématuré', 'Néonatologie', 'prematurite, prematuré, naissance avant terme'],
            ['KA60', 'Sepsis bactérien du nouveau-né', 'Néonatologie', 'infection neonatale, sepsis neonatal'],
            ['KA87', 'Ictère néonatal', 'Néonatologie', 'jaunisse du nouveau-ne, bilirubine'],
            // ---- 21 Symptômes et signes
            ['MD11', 'Anomalies de la respiration', 'Symptômes', 'dyspnee, essoufflement, difficulte respiratoire, gene respiratoire'],
            ['MD12', 'Toux', 'Symptômes', 'toux'],
            ['MD30', 'Douleur thoracique', 'Symptômes', 'douleur poitrine, oppression thoracique'],
            ['MD81', 'Douleur abdominale', 'Symptômes', 'mal de ventre, douleur ventre, abdomen'],
            ['MD90', 'Nausées ou vomissements', 'Symptômes', 'nausees, vomissements'],
            ['MG22', 'Fatigue', 'Symptômes', 'asthenie, fatigue, epuisement'],
            ['MG26', 'Fièvre, sans précision', 'Symptômes', 'fievre, hyperthermie, temperature'],
            ['MG29', 'Œdème', 'Symptômes', 'oedeme, gonflement, jambes gonflees'],
            ['MG45', 'Syncope et collapsus', 'Symptômes', 'malaise, perte de connaissance, evanouissement, syncope'],
            // ---- 22 Traumatismes, intoxications
            ['NA07', 'Lésion traumatique intracrânienne', 'Traumatologie', 'traumatisme cranien, tc, accident, coma, commotion'],
            ['NB32', 'Fracture de côte, du sternum ou du rachis thoracique', 'Traumatologie', 'fracture cotes, thorax, accident'],
            ['NC12', 'Fracture de l\'épaule ou du bras', 'Traumatologie', 'fracture humerus, epaule, bras, chute'],
            ['NC32', 'Fracture de l\'avant-bras', 'Traumatologie', 'fracture radius, cubitus, poignet, avant-bras, chute'],
            ['NC52', 'Fracture du poignet ou de la main', 'Traumatologie', 'fracture main, doigts, poignet'],
            ['NC72', 'Fracture du fémur', 'Traumatologie', 'fracture femur, col du femur, hanche, cuisse, chute personne agee'],
            ['NC92', 'Fracture de la jambe, y compris la cheville', 'Traumatologie', 'fracture tibia, perone, cheville, jambe, accident moto'],
            ['ND11', 'Luxation ou entorse de la cheville', 'Traumatologie', 'entorse cheville, cheville tordue, foulure'],
            ['ND12', 'Fracture du pied', 'Traumatologie', 'fracture pied, orteil, metatarse'],
            ['NE60', 'Effets nocifs de médicaments ou substances médicamenteuses', 'Toxicologie', 'intoxication medicamenteuse, surdosage, overdose'],
            ['NE61', 'Effet toxique du venin d\'animaux', 'Toxicologie', 'morsure de serpent, envenimation, piqure scorpion'],
            // ---- 24 Motifs de recours
            ['QA00', 'Examen médical général de personnes sans plainte', 'Motifs de recours', 'bilan de sante, visite de routine, certificat medical, controle'],
            ['QC00', 'Besoin de vaccination', 'Motifs de recours', 'vaccin, vaccination, rappel, pev'],
        ];

        foreach ($data as [$code, $libelle, $chapitre, $mots]) {
            CimCode::updateOrCreate(['code' => $code], [
                'libelle' => $libelle,
                'chapitre' => $chapitre,
                // Les mots-clés sont stockés sans accents ni majuscules pour une recherche tolérante.
                'mots_cles' => Str::lower(Str::ascii($libelle)).', '.Str::lower(Str::ascii($mots)),
                'actif' => true,
            ]);
        }
    }
}
