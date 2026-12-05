#!/usr/bin/env python3
"""
Generate a .sql file that inserts fake experiments into an existing eLabFTW database.

Only the experiments table is touched. Rows get realistic-looking scientific titles, HTML bodies with a long-tailed
size distribution (median ~3 KB, some over 100 KB), dates spread over ten years, valid elabids and, for some rows,
custom fields in metadata so metadata_search gets filled too.

Usage:
    python3 gen-experiments-sql.py                                  # 100k rows for user 1 in team 1 -> generated-experiments.sql
    python3 gen-experiments-sql.py -n 20000 --userid 1,2,3 --team 1 -o out.sql

Then, from the host:
    docker cp generated-experiments.sql mysql:/
    elabctl mysql
    MySQL> source /generated-experiments.sql;

The user ids and the team must exist (userid has a foreign key to users).
To remove the rows again: DELETE FROM experiments WHERE title LIKE '%[fake]';
"""

import argparse
import datetime
import hashlib
import json
import random

TECHNIQUES = [
    'Western blot', 'qPCR', 'RT-qPCR', 'PCR amplification', 'Gel electrophoresis', 'SDS-PAGE', 'ELISA', 'Flow cytometry',
    'Confocal microscopy', 'Fluorescence microscopy', 'Electron microscopy', 'Cryo-EM', 'X-ray crystallography',
    'NMR spectroscopy', 'Mass spectrometry', 'LC-MS', 'GC-MS', 'HPLC', 'FPLC purification', 'UV-Vis spectroscopy',
    'Raman spectroscopy', 'FTIR', 'Circular dichroism', 'Isothermal titration calorimetry', 'Surface plasmon resonance',
    'Dynamic light scattering', 'Cell culture', 'Transfection', 'Transformation', 'Cloning', 'Gibson assembly',
    'Site-directed mutagenesis', 'CRISPR knockout', 'siRNA knockdown', 'Immunoprecipitation', 'ChIP-seq', 'RNA-seq',
    'Single-cell RNA-seq', 'Whole genome sequencing', 'Protein expression', 'Protein purification', 'Enzyme kinetics',
    'Thermal shift assay', 'Cell viability assay', 'MTT assay', 'Colony forming assay', 'Wound healing assay',
    'Immunohistochemistry', 'Immunofluorescence', 'Patch clamp recording', 'Calcium imaging', 'Titration',
    'Recrystallization', 'Column chromatography', 'Thin layer chromatography', 'Distillation', 'Suzuki coupling',
    'Grignard reaction', 'Esterification', 'Hydrogenation', 'Polymerization', 'Sol-gel synthesis', 'Spin coating',
    'Atomic layer deposition', 'Thin film annealing', 'XRD characterization', 'SEM imaging', 'AFM imaging',
    'Cyclic voltammetry', 'Impedance spectroscopy', 'Tensile testing', 'Quantum dot synthesis', 'Laser alignment',
    'Interferometry', 'Photoluminescence', 'Hall effect measurement', 'Cryostat cooldown', 'Simulation run',
]

SUBJECTS = [
    'HEK293 cells', 'HeLa cells', 'CHO cells', 'E. coli BL21', 'E. coli DH5alpha', 'S. cerevisiae', 'Arabidopsis thaliana',
    'C. elegans', 'Drosophila larvae', 'zebrafish embryos', 'mouse liver tissue', 'mouse brain slices', 'human PBMCs',
    'primary neurons', 'iPSC-derived cardiomyocytes', 'organoids', 'plasmid pET28a', 'plasmid pUC19', 'GFP fusion protein',
    'lysozyme', 'BSA', 'insulin', 'hemoglobin', 'kinase domain', 'membrane protein', 'antibody clone 4G8', 'mRNA extract',
    'genomic DNA', 'cDNA library', 'peptide library', 'graphene oxide', 'perovskite film', 'silicon wafer', 'gold nanoparticles',
    'silver nanowires', 'titanium dioxide', 'zeolite', 'MOF-5', 'polystyrene beads', 'PEG hydrogel', 'PDMS chip',
    'lithium iron phosphate', 'catalyst batch', 'benzaldehyde', 'acetophenone', 'ferrocene', 'cisplatin', 'caffeine',
    'paracetamol', 'aspirin', 'glucose', 'ethanol', 'acetonitrile', 'buffer stock', 'soil samples', 'seawater samples',
]

CONDITIONS = [
    'at 37 C', 'at 4 C', 'at room temperature', 'under nitrogen', 'under argon', 'in the dark', 'after heat shock',
    'with 10 mM DTT', 'with protease inhibitors', 'at pH 7.4', 'at pH 5.5', 'overnight', 'for 2 h', 'for 30 min',
    'with DMSO control', 'in triplicate', 'at high salt', 'with 1 percent SDS', 'under hypoxia', 'after starvation',
    'with 100 nM drug', 'dose response', 'time course', 'optimization', 'second attempt', 'repeat', 'pilot', 'scale-up',
]

VOCAB = [
    'sample', 'buffer', 'protocol', 'incubation', 'result', 'measurement', 'solution', 'temperature', 'concentration',
    'control', 'replicate', 'analysis', 'plate', 'assay', 'column', 'gel', 'blot', 'centrifuge', 'pellet', 'supernatant',
    'lysate', 'lysis', 'elution', 'wash', 'resuspend', 'vortex', 'pipette', 'aliquot', 'dilution', 'stock', 'reagent',
    'antibody', 'primary', 'secondary', 'blocking', 'membrane', 'transfer', 'band', 'ladder', 'marker', 'loading',
    'protein', 'peptide', 'enzyme', 'substrate', 'inhibitor', 'activity', 'kinetics', 'affinity', 'binding', 'ligand',
    'receptor', 'expression', 'induction', 'IPTG', 'culture', 'medium', 'agar', 'colony', 'clone', 'plasmid', 'vector',
    'insert', 'primer', 'template', 'polymerase', 'ligase', 'restriction', 'digest', 'sequencing', 'reads', 'alignment',
    'genome', 'transcript', 'mutation', 'variant', 'allele', 'phenotype', 'genotype', 'knockout', 'wildtype', 'mutant',
    'cells', 'confluence', 'passage', 'trypsin', 'seeding', 'density', 'viability', 'apoptosis', 'proliferation',
    'migration', 'staining', 'DAPI', 'fluorescence', 'microscope', 'objective', 'exposure', 'channel', 'image',
    'spectrum', 'peak', 'baseline', 'absorbance', 'emission', 'excitation', 'wavelength', 'intensity', 'signal', 'noise',
    'calibration', 'standard', 'curve', 'linear', 'regression', 'fit', 'error', 'deviation', 'mean', 'median', 'outlier',
    'significant', 'statistics', 'reaction', 'yield', 'purity', 'crude', 'product', 'reagent', 'catalyst', 'solvent',
    'reflux', 'stirring', 'filtration', 'evaporation', 'drying', 'crystal', 'precipitate', 'mixture', 'fraction',
    'retention', 'eluent', 'gradient', 'flow', 'pressure', 'vacuum', 'oxidation', 'reduction', 'electrode', 'current',
    'voltage', 'resistance', 'capacitance', 'conductivity', 'film', 'substrate', 'thickness', 'annealing', 'deposition',
    'lattice', 'diffraction', 'grain', 'surface', 'roughness', 'morphology', 'nanoparticle', 'dispersion', 'aggregation',
    'laser', 'beam', 'optics', 'detector', 'photon', 'quantum', 'coherence', 'entanglement', 'magnetic', 'field',
    'sensor', 'sample holder', 'cryostat', 'vacuum chamber', 'simulation', 'model', 'parameter', 'iteration', 'converged',
    'notebook', 'observation', 'unexpected', 'contamination', 'repeat', 'troubleshooting', 'optimized', 'consistent',
    'negative', 'positive', 'background', 'normalized', 'ratio', 'threshold', 'validated', 'discarded', 'stored',
    'freezer', 'fridge', 'bench', 'hood', 'autoclave', 'sterile', 'ethanol', 'water', 'saline', 'Tris', 'HEPES', 'PBS',
    'glycerol', 'EDTA', 'NaCl', 'MgCl2', 'imidazole', 'agarose', 'acrylamide', 'TEMED', 'APS', 'methanol', 'acetone',
]

UNITS = ['mM', 'uM', 'nM', 'mg/mL', 'ug/mL', 'uL', 'mL', 'g', 'mg', 'rpm', 'x g', 'min', 'h', 'C', 'nm', 'mV', 'Hz', 'K']
FAKE_SUFFIX = ' [fake]'


def words(rng: random.Random, n: int) -> str:
    out = []
    for _ in range(n):
        r = rng.random()
        if r < 0.06:
            out.append(f'{rng.choice([0.1, 0.5, 1, 2, 5, 10, 25, 50, 100, 250, 500, 1000])} {rng.choice(UNITS)}')
        elif r < 0.10:
            out.append(rng.choice(SUBJECTS))
        else:
            out.append(rng.choice(VOCAB))
    return ' '.join(out)


def sentence(rng: random.Random) -> str:
    s = words(rng, rng.randint(6, 18))
    return s[0].upper() + s[1:] + '.'


def body(rng: random.Random) -> str:
    # lognormal word count: median ~330 words, long tail capped at 30k words
    remaining = min(int(rng.lognormvariate(5.8, 1.1)), 30000)
    parts = [f'<h2>Aim</h2><p>{sentence(rng)}</p>', '<h2>Procedure</h2>']
    if rng.random() < 0.5:
        steps = ''.join(f'<li>{sentence(rng)}</li>' for _ in range(rng.randint(3, 8)))
        parts.append(f'<ol>{steps}</ol>')
    while remaining > 0:
        k = min(remaining, rng.randint(20, 120))
        remaining -= k
        parts.append('<p>' + ' '.join(sentence(rng) for _ in range(max(1, k // 12))) + '</p>')
    if rng.random() < 0.3:
        rows = ''.join(
            f'<tr><td>{rng.choice(SUBJECTS)}</td><td>{rng.uniform(0, 100):.2f}</td><td>{rng.uniform(0, 5):.3f}</td></tr>'
            for _ in range(rng.randint(3, 12))
        )
        parts.append(f'<h2>Results</h2><table><tr><th>Sample</th><th>Value</th><th>SD</th></tr>{rows}</table>')
    parts.append(f'<h2>Conclusion</h2><p>{sentence(rng)}</p>')
    return ''.join(parts)


def title(rng: random.Random) -> str:
    t = f'{rng.choice(TECHNIQUES)} of {rng.choice(SUBJECTS)} {rng.choice(CONDITIONS)}'
    if rng.random() < 0.4:
        t += f' #{rng.randint(1, 999)}'
    return t + FAKE_SUFFIX


def metadata(rng: random.Random) -> str | None:
    if rng.random() >= 0.3:
        return None
    fields = {}
    for name in rng.sample(['Operator', 'Instrument', 'Batch', 'Lot number', 'Temperature', 'Buffer', 'Project', 'Notes'], rng.randint(1, 5)):
        fields[name] = {'type': 'text', 'value': words(rng, rng.randint(1, 4))}
    return json.dumps({'extra_fields': fields})


def sql_str(value: str | None) -> str:
    if value is None:
        return 'NULL'
    return "'" + value.replace('\\', '\\\\').replace("'", "\\'") + "'"


def main() -> None:
    parser = argparse.ArgumentParser(description='Generate a .sql file with fake eLabFTW experiments.')
    parser.add_argument('-n', '--count', type=int, default=100_000, help='number of experiments (default 100000)')
    parser.add_argument('--userid', default='1', help='owner user id, or a comma-separated list to spread rows (default 1)')
    parser.add_argument('--team', type=int, default=1, help='team id (default 1)')
    parser.add_argument('--batch', type=int, default=200, help='rows per INSERT statement (default 200)')
    parser.add_argument('--seed', type=int, default=42, help='random seed, for reproducible data (default 42)')
    parser.add_argument('-o', '--output', default='generated-experiments.sql', help='output file (default generated-experiments.sql)')
    args = parser.parse_args()

    rng = random.Random(args.seed)
    userids = [int(u) for u in args.userid.split(',')]
    can = sql_str('{"teams": [], "teamgroups": [], "users": []}')
    start = datetime.date.today() - datetime.timedelta(days=3650)
    columns = '(team, userid, title, date, body, elabid, canread, canwrite, metadata, created_at, modified_at)'

    with open(args.output, 'w', encoding='utf-8') as out:
        out.write('-- fake experiments for eLabFTW, generated by gen-experiments-sql.py\n')
        out.write('SET NAMES utf8mb4;\nSET autocommit = 0;\nSET unique_checks = 0;\n\n')
        rows = []
        for i in range(1, args.count + 1):
            date = start + datetime.timedelta(days=rng.randint(0, 3650))
            created = f'{date.isoformat()} {rng.randint(7, 19):02d}:{rng.randint(0, 59):02d}:{rng.randint(0, 59):02d}'
            elabid = date.strftime('%Y%m%d') + '-' + hashlib.sha1(f'{args.seed}-{i}-{rng.random()}'.encode()).hexdigest()
            rows.append('({}, {}, {}, {}, {}, {}, {}, {}, {}, {}, {})'.format(
                args.team, rng.choice(userids), sql_str(title(rng)), sql_str(date.isoformat()), sql_str(body(rng)),
                sql_str(elabid), can, can, sql_str(metadata(rng)), sql_str(created), sql_str(created),
            ))
            if len(rows) == args.batch or i == args.count:
                out.write(f'INSERT INTO experiments {columns} VALUES\n' + ',\n'.join(rows) + ';\n')
                rows = []
            if i % 10_000 == 0:
                out.write('COMMIT;\n')
        out.write('COMMIT;\nSET unique_checks = 1;\nSET autocommit = 1;\n')
    print(f'Wrote {args.count} experiments to {args.output}')


if __name__ == '__main__':
    main()
