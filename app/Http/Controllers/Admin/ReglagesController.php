<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bloc;
use App\Models\CategorieHospitalisation;
use App\Models\DemandeExamen;
use App\Models\ExamenCatalogue;
use App\Models\JournalActivite;
use App\Models\Lit;
use App\Models\Mutuelle;
use App\Models\User;
use App\Notifications\NotificationInterne;
use App\Services\JournalService;
use App\Services\ReglagesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * « Tarifs & réglages » (Directeur seul) : catégories d'hospitalisation et tarifs par nuitée, affectation des lits,
 * catalogue des examens, assurances / mutuelles (taux par catégorie d'actes) et paramètres généraux. Chaque
 * modification est horodatée et inscrite au journal.
 */
class ReglagesController extends Controller
{
    public const ONGLETS = ['hospitalisation' => 'Hospitalisation', 'examens' => 'Examens', 'assurances' => 'Assurances', 'parametres' => 'Paramètres'];

    public function __construct(protected ReglagesService $reglages, protected JournalService $journal) {}

    public function index(Request $request): View
    {
        $onglet = array_key_exists($request->input('onglet'), self::ONGLETS) ? $request->input('onglet') : 'hospitalisation';

        $categories = CategorieHospitalisation::with('auteur')->withCount('lits')->orderByDesc('par_defaut')->orderBy('tarif_nuitee')->get();
        // Lits qui suivent la catégorie par défaut sans y être rattachés : sans catégorie, ou rattachés à une catégorie désactivée
        $litsParDefaut = Lit::whereNull('categorie_hospitalisation_id')->orWhereIn('categorie_hospitalisation_id', $categories->where('actif', false)->pluck('id'))->count();
        $blocs = Bloc::with(['lits' => fn ($q) => $q->with('categorie')->orderBy('numero')])->orderBy('nom')->get()->filter(fn ($b) => $b->lits->isNotEmpty());

        $type = in_array($request->input('type'), array_keys(DemandeExamen::TYPES), true) ? $request->input('type') : null;
        $recherche = trim((string) $request->input('q', ''));
        $examens = ExamenCatalogue::with('auteur')
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($recherche !== '', fn ($q) => $q->where('libelle', 'like', '%'.$recherche.'%'))
            ->orderBy('type')->orderBy('libelle')->get();
        $compteurs = ExamenCatalogue::selectRaw('type, COUNT(*) as n, SUM(actif) as actifs')->groupBy('type')->get()->keyBy('type');

        $mutuelles = Mutuelle::with(['auteur', 'medicamentsExclus' => fn ($q) => $q->orderBy('nom_molecule')])
            ->withCount(['factures', 'patients'])->orderByDesc('actif')->orderBy('nom')->get();
        $nonRemboursables = \App\Models\MedicamentStock::where('remboursable', false)->orderBy('nom_molecule')->get();

        $parametres = collect($this->reglages->liste())->groupBy('groupe', true);
        $historique = JournalActivite::with('user')->where('action', 'like', 'reglages.%')->latest('created_at')->limit(12)->get();

        return view('admin.reglages', [
            'onglet' => $onglet, 'onglets' => self::ONGLETS, 'categories' => $categories, 'litsParDefaut' => $litsParDefaut, 'blocs' => $blocs,
            'examens' => $examens, 'compteurs' => $compteurs, 'type' => $type, 'recherche' => $recherche, 'types' => DemandeExamen::TYPES,
            'mutuelles' => $mutuelles, 'nonRemboursables' => $nonRemboursables, 'categoriesAssurance' => Mutuelle::CATEGORIES,
            'parametres' => $parametres, 'groupes' => ReglagesService::GROUPES, 'historique' => $historique,
            'minimumNuitees' => $this->reglages->liste()['hospitalisation_minimum_nuitees'],
        ]);
    }

    // ------------------------------------------------------------------ Paramètres

    public function parametres(Request $request): RedirectResponse
    {
        $cles = array_keys(array_intersect_key((array) $request->input('parametres', []), ReglagesService::PARAMETRES));
        $data = $request->validate($this->reglages->regles($cles), [], $this->noms($cles));
        $valeurs = $data['parametres'] ?? [];

        $alerte = $valeurs['peremption_alerte_jours'] ?? config('gesthos.peremption_alerte_jours');
        $critique = $valeurs['peremption_critique_jours'] ?? config('gesthos.peremption_critique_jours');
        if ((int) $critique > (int) $alerte) {
            return back()->withErrors(['parametres.peremption_critique_jours' => 'La péremption critique doit être inférieure ou égale au délai d\'alerte.'])->withInput();
        }

        $changements = $this->reglages->modifier($valeurs, $request->user());

        return $this->retour($request, $changements ? count($changements).' réglage(s) enregistré(s).' : 'Aucun changement.');
    }

    public function reinitialiser(Request $request, string $cle): RedirectResponse
    {
        abort_unless(array_key_exists($cle, ReglagesService::PARAMETRES), 404);
        $this->reglages->reinitialiser($cle, $request->user());

        return $this->retour($request, 'Valeur par défaut rétablie : '.ReglagesService::PARAMETRES[$cle]['libelle'].'.');
    }

    // ------------------------------------------------------------------ Catalogue des examens

    public function examenStore(Request $request): RedirectResponse
    {
        $data = $this->validerExamen($request);
        $examen = ExamenCatalogue::create($data + ['actif' => true, 'updated_by' => $request->user()->id]);
        $this->journal->log('reglages.examen', sprintf('Catalogue : examen « %s » ajouté (%s, %s)', $examen->libelle, $examen->typeLabel(), $this->montant($examen->prix)), null, $request->user());

        return $this->retour($request, 'Examen « '.$examen->libelle.' » ajouté au catalogue.', 'examens');
    }

    public function examenUpdate(Request $request, ExamenCatalogue $examen): RedirectResponse
    {
        $data = $this->validerExamen($request, $examen);
        $data['actif'] = $request->boolean('actif');
        $avant = $examen->only(['type', 'libelle', 'prix', 'actif']);
        $examen->update($data + ['updated_by' => $request->user()->id]);

        $details = [];
        if ($avant['libelle'] !== $examen->libelle) $details[] = 'libellé « '.$avant['libelle'].' » → « '.$examen->libelle.' »';
        if ($avant['type'] !== $examen->type) $details[] = 'type '.(DemandeExamen::TYPES[$avant['type']] ?? $avant['type']).' → '.$examen->typeLabel();
        if ((float) $avant['prix'] !== (float) $examen->prix) $details[] = 'prix '.$this->montant($avant['prix']).' → '.$this->montant($examen->prix);
        if ((bool) $avant['actif'] !== $examen->actif) $details[] = $examen->actif ? 'réactivé' : 'désactivé';
        if ($details) {
            $this->journal->log('reglages.examen', 'Catalogue : examen « '.$examen->libelle.' » modifié ('.implode(', ', $details).')', null, $request->user());
        }

        return $this->retour($request, $details ? 'Examen « '.$examen->libelle.' » mis à jour.' : 'Aucun changement.', 'examens');
    }

    public function examenDestroy(Request $request, ExamenCatalogue $examen): RedirectResponse
    {
        $examen->delete();
        $this->journal->log('reglages.examen', sprintf('Catalogue : examen « %s » supprimé (%s, %s)', $examen->libelle, $examen->typeLabel(), $this->montant($examen->prix)), null, $request->user());

        return $this->retour($request, 'Examen « '.$examen->libelle.' » supprimé du catalogue. Les demandes déjà faites gardent leur prix.', 'examens');
    }

    // ------------------------------------------------------------------ Assurances / mutuelles

    public function mutuelleStore(Request $request): RedirectResponse
    {
        $data = $this->validerMutuelle($request);
        $mutuelle = Mutuelle::create($data + ['actif' => true, 'updated_by' => $request->user()->id]);
        $this->journal->log('reglages.assurance', sprintf('Assurances : mutuelle « %s » ajoutée (%s)', $mutuelle->nom, Mutuelle::resumeTaux($mutuelle->taux())), null, $request->user());
        $this->prevenirPharmacie($mutuelle, 'Nouvelle assurance : '.$mutuelle->nom);

        return $this->retour($request, 'Mutuelle « '.$mutuelle->nom.' » ajoutée. La caisse peut la choisir sur les factures ; la pharmacie a été prévenue pour les médicaments non remboursés.', 'assurances');
    }

    public function mutuelleUpdate(Request $request, Mutuelle $mutuelle): RedirectResponse
    {
        $data = $this->validerMutuelle($request, $mutuelle);
        $data['actif'] = $request->boolean('actif');
        $avant = $mutuelle->only(array_merge(['nom', 'actif'], array_map(fn ($c) => 'taux_'.$c, array_keys(Mutuelle::CATEGORIES))));
        $mutuelle->update($data + ['updated_by' => $request->user()->id]);

        $details = [];
        if ($avant['nom'] !== $mutuelle->nom) $details[] = 'nom « '.$avant['nom'].' » → « '.$mutuelle->nom.' »';
        foreach (Mutuelle::CATEGORIES as $c => $libelle) {
            if ((int) $avant['taux_'.$c] !== (int) $mutuelle->{'taux_'.$c}) {
                $details[] = mb_strtolower($libelle).' '.$avant['taux_'.$c].' % → '.$mutuelle->{'taux_'.$c}.' %';
            }
        }
        if ((bool) $avant['actif'] !== $mutuelle->actif) $details[] = $mutuelle->actif ? 'réactivée' : 'désactivée';
        if ($details) {
            $this->journal->log('reglages.assurance', 'Assurances : mutuelle « '.$mutuelle->nom.' » modifiée ('.implode(', ', $details).')', null, $request->user());
        }
        if ((int) $avant['taux_medicament'] === 0 && $mutuelle->taux_medicament > 0) {
            $this->prevenirPharmacie($mutuelle, $mutuelle->nom.' couvre désormais les médicaments');
        }

        return $this->retour($request, $details
            ? 'Mutuelle « '.$mutuelle->nom.' » mise à jour. Les factures déjà émises gardent leurs taux ; la caisse peut les reprendre sur une facture ouverte.'
            : 'Aucun changement.', 'assurances');
    }

    public function mutuelleDestroy(Request $request, Mutuelle $mutuelle): RedirectResponse
    {
        if ($mutuelle->factures()->exists()) {
            return redirect()->route('admin.reglages.index', ['onglet' => 'assurances'])
                ->withErrors(['mutuelle' => 'La mutuelle « '.$mutuelle->nom.' » figure déjà sur des factures : désactivez-la plutôt que de la supprimer.']);
        }
        $mutuelle->delete(); // les fiches patients qui la mémorisaient gardent le nom de l'organisme
        $this->journal->log('reglages.assurance', 'Assurances : mutuelle « '.$mutuelle->nom.' » supprimée', null, $request->user());

        return $this->retour($request, 'Mutuelle « '.$mutuelle->nom.' » supprimée.', 'assurances');
    }

    /** Le pharmacien indique ensuite les médicaments que cette mutuelle ne rembourse pas. */
    protected function prevenirPharmacie(Mutuelle $mutuelle, string $titre): void
    {
        if ($mutuelle->taux_medicament <= 0) {
            return;
        }
        Notification::send(User::role(\App\Enums\Role::Pharmacien)->actifs()->get(), new NotificationInterne(
            $titre,
            sprintf('%s rembourse les médicaments à %d %%. Indiquez ceux qu\'elle ne rembourse pas dans « Remboursements ».', $mutuelle->nom, $mutuelle->taux_medicament),
            route('pharmacie.remboursements'), 'info', 'assurance'
        ));
    }

    // ------------------------------------------------------------------ Hospitalisation

    public function categorieStore(Request $request): RedirectResponse
    {
        $data = $this->validerCategorie($request);
        $categorie = DB::transaction(function () use ($data, $request) {
            if ($request->boolean('par_defaut')) {
                CategorieHospitalisation::query()->update(['par_defaut' => false]);
            }

            return CategorieHospitalisation::create($data + [
                'par_defaut' => $request->boolean('par_defaut') || ! CategorieHospitalisation::where('par_defaut', true)->exists(),
                'actif' => true, 'updated_by' => $request->user()->id,
            ]);
        });
        $this->journal->log('reglages.hospitalisation', sprintf('Hospitalisation : catégorie « %s » créée (%s / nuitée)', $categorie->nom, $this->montant($categorie->tarif_nuitee)), null, $request->user());
        $this->reglages->appliquer();

        return $this->retour($request, 'Catégorie « '.$categorie->nom.' » créée.', 'hospitalisation');
    }

    public function categorieUpdate(Request $request, CategorieHospitalisation $categorie): RedirectResponse
    {
        $data = $this->validerCategorie($request, $categorie);
        $parDefaut = $request->boolean('par_defaut') || $categorie->par_defaut;
        $actif = $parDefaut ? true : $request->boolean('actif');
        $avant = $categorie->only(['nom', 'tarif_nuitee', 'par_defaut', 'actif']);

        DB::transaction(function () use ($categorie, $data, $parDefaut, $actif, $request) {
            if ($parDefaut && ! $categorie->par_defaut) {
                CategorieHospitalisation::where('id', '!=', $categorie->id)->update(['par_defaut' => false]);
            }
            $categorie->update($data + ['par_defaut' => $parDefaut, 'actif' => $actif, 'updated_by' => $request->user()->id]);
        });

        $details = [];
        if ($avant['nom'] !== $categorie->nom) $details[] = 'nom « '.$avant['nom'].' » → « '.$categorie->nom.' »';
        if ((float) $avant['tarif_nuitee'] !== (float) $categorie->tarif_nuitee) $details[] = 'tarif '.$this->montant($avant['tarif_nuitee']).' → '.$this->montant($categorie->tarif_nuitee).' / nuitée';
        if (! $avant['par_defaut'] && $categorie->par_defaut) $details[] = 'devient la catégorie par défaut';
        if ((bool) $avant['actif'] !== $categorie->actif) $details[] = $categorie->actif ? 'réactivée' : 'désactivée';
        if ($details) {
            $this->journal->log('reglages.hospitalisation', 'Hospitalisation : catégorie « '.$categorie->nom.' » modifiée ('.implode(', ', $details).')', null, $request->user());
        }
        $this->reglages->appliquer();

        return $this->retour($request, $details ? 'Catégorie « '.$categorie->nom.' » mise à jour. Les séjours déjà commencés gardent leur tarif.' : 'Aucun changement.', 'hospitalisation');
    }

    public function categorieDestroy(Request $request, CategorieHospitalisation $categorie): RedirectResponse
    {
        if ($categorie->par_defaut) {
            return back()->withErrors(['categorie' => 'La catégorie par défaut ne peut pas être supprimée : choisissez d\'abord une autre catégorie par défaut.']);
        }
        $nbLits = $categorie->lits()->count();
        $categorie->delete(); // les lits rattachés reviennent à la catégorie par défaut (clé étrangère « set null »)
        $this->journal->log('reglages.hospitalisation', sprintf('Hospitalisation : catégorie « %s » supprimée (%d lit(s) repassé(s) en catégorie par défaut)', $categorie->nom, $nbLits), null, $request->user());

        return $this->retour($request, 'Catégorie « '.$categorie->nom.' » supprimée'.($nbLits ? ' ; ses '.$nbLits.' lit(s) suivent la catégorie par défaut.' : '.'), 'hospitalisation');
    }

    /** Affectation des lits aux catégories (formulaire groupé par bloc). */
    public function lits(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lits' => ['required', 'array'],
            'lits.*' => ['nullable', 'integer', Rule::exists('categories_hospitalisation', 'id')],
        ]);
        $categories = CategorieHospitalisation::pluck('nom', 'id');
        $changes = 0;
        foreach (Lit::whereIn('id', array_keys($data['lits']))->get() as $lit) {
            $nouvelle = $data['lits'][$lit->id] ? (int) $data['lits'][$lit->id] : null;
            if ($lit->categorie_hospitalisation_id !== $nouvelle) {
                $lit->update(['categorie_hospitalisation_id' => $nouvelle]);
                $changes++;
            }
        }
        if ($changes) {
            $this->journal->log('reglages.hospitalisation', sprintf('Hospitalisation : catégorie de %d lit(s) modifiée', $changes), null, $request->user());
        }

        return $this->retour($request, $changes ? $changes.' lit(s) mis à jour. Un patient déjà hospitalisé garde le tarif de son entrée.' : 'Aucun changement.', 'hospitalisation');
    }

    // ------------------------------------------------------------------ Outils

    protected function validerExamen(Request $request, ?ExamenCatalogue $examen = null): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(array_keys(DemandeExamen::TYPES))],
            'libelle' => ['required', 'string', 'max:150', Rule::unique('examens_catalogue', 'libelle')->where('type', $request->input('type'))->ignore($examen?->id)],
            'prix' => ['required', 'integer', 'min:0', 'max:100000000'],
        ], ['libelle.unique' => 'Cet examen existe déjà dans le catalogue pour ce type.'], ['libelle' => 'libellé']);
    }

    protected function validerMutuelle(Request $request, ?Mutuelle $mutuelle = null): array
    {
        $regles = [
            'nom' => ['required', 'string', 'max:100', Rule::unique('mutuelles', 'nom')->ignore($mutuelle?->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ];
        $noms = [];
        foreach (Mutuelle::CATEGORIES as $c => $libelle) {
            $regles['taux_'.$c] = ['required', 'integer', 'min:0', 'max:100'];
            $noms['taux_'.$c] = 'taux « '.mb_strtolower($libelle).' »';
        }

        return $request->validate($regles, ['nom.unique' => 'Une mutuelle porte déjà ce nom.'], $noms);
    }

    protected function validerCategorie(Request $request, ?CategorieHospitalisation $categorie = null): array
    {
        return $request->validate([
            'nom' => ['required', 'string', 'max:100', Rule::unique('categories_hospitalisation', 'nom')->ignore($categorie?->id)],
            'tarif_nuitee' => ['required', 'integer', 'min:0', 'max:100000000'],
            'description' => ['nullable', 'string', 'max:255'],
        ], ['nom.unique' => 'Une catégorie porte déjà ce nom.'], ['tarif_nuitee' => 'tarif par nuitée']);
    }

    protected function noms(array $cles): array
    {
        $noms = [];
        foreach ($cles as $cle) {
            $noms['parametres.'.$cle] = mb_strtolower(ReglagesService::PARAMETRES[$cle]['libelle']);
        }

        return $noms;
    }

    protected function montant(mixed $valeur): string
    {
        return number_format((float) $valeur, 0, ',', ' ').' '.config('gesthos.devise');
    }

    protected function retour(Request $request, string $message, ?string $onglet = null): RedirectResponse
    {
        $onglet ??= $request->input('onglet', 'parametres');

        return redirect()->route('admin.reglages.index', array_filter(['onglet' => $onglet, 'type' => $request->input('filtre_type')]))->with('success', $message);
    }
}
