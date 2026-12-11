<?php
/**
 * ClassMate - Common Unified Footer & Confirmation Modal
 */
?>
    </main>

    <footer class="app-footer no-print">
      <div><strong>ClassMate</strong> &mdash; Integrated Coaching Class Management System</div>
      <div>Shared Database: <code>classmate_final_db</code></div>
    </footer>
  </div>
</div>

<div class="cm-modal-backdrop" id="confirmModal" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
  <div class="cm-modal">
    <h3 id="confirmModalTitle">Confirm Action</h3>
    <p id="confirmModalMessage">Are you sure you want to proceed?</p>
    <div style="display:flex; justify-content:flex-end; gap:10px; flex-wrap:wrap;">
      <button type="button" class="btn btn-secondary" id="confirmModalCancel">Cancel</button>
      <button type="button" class="btn btn-danger" id="confirmModalProceed">Confirm Delete</button>
    </div>
  </div>
</div>

<script src="<?php echo e(url('assets/js/app.js')); ?>"></script>
</body>
</html>
